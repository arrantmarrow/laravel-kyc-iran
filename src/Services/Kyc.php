<?php
declare(strict_types=1);

namespace KycIran\Services;

use Illuminate\Support\Facades\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use KycIran\Contracts\Provider;
use KycIran\Events\LevelChanged;
use KycIran\Events\StepApproved;
use KycIran\Events\StepRejected;
use KycIran\Events\StepSubmitted;
use KycIran\Models\KycFile;
use KycIran\Models\KycOtp;
use KycIran\Models\KycStep;
use KycIran\Support\KycException;
use KycIran\Support\Validators;

final class Kyc
{
    public function __construct(
        private Provider $provider,
        private FileVault $vault,
        private OtpService $otp,
        private Audit $audit,
    ) {
    }

    /** @return list<string> step keys in the configured order */
    public function stepKeys(): array
    {
        return array_keys((array) config('kyc.steps'));
    }

    public function stepType(string $step): ?string
    {
        return config("kyc.steps.$step.type");
    }

    /** @return array<int,array{name:string,steps:list<string>}> */
    public function levels(): array
    {
        $levels = (array) config('kyc.levels');
        ksort($levels);
        return $levels;
    }

    /** Steps required for level $n (cumulative). */
    public function stepsForLevel(int $n): array
    {
        $out = [];
        foreach ($this->levels() as $i => $def) {
            if ($i <= $n) {
                array_push($out, ...$def['steps']);
            }
        }
        return array_values(array_unique($out));
    }

    public function level(int $userId): int
    {
        $approved = KycStep::where('user_id', $userId)->where('status', KycStep::APPROVED)->pluck('step')->all();
        $level = 0;
        foreach (array_keys($this->levels()) as $n) {
            if (array_diff($this->stepsForLevel($n), $approved)) {
                break;
            }
            $level = $n;
        }
        return $level;
    }

    private function isLocked(int $userId, string $step, array $existing): bool
    {
        if (!config('kyc.sequential', true)) {
            return false;
        }
        $keys = $this->stepKeys();
        $i = array_search($step, $keys, true);
        if ($i === false || $i === 0) {
            return false;
        }
        $prev = $existing[$keys[$i - 1]] ?? null;
        return !$prev || $prev->status === KycStep::REJECTED;
    }

    /** What the user (or your UI) needs to render the KYC page. Card numbers are masked. */
    public function status(int $userId): array
    {
        $existing = KycStep::where('user_id', $userId)->get()->keyBy('step')->all();
        $steps = [];
        foreach ($this->stepKeys() as $key) {
            $s = $existing[$key] ?? null;
            $steps[$key] = [
                'type' => $this->stepType($key),
                'status' => $s?->status,
                'reject_reason' => $s?->status === KycStep::REJECTED ? $s->reject_reason : null,
                'locked' => !$s && $this->isLocked($userId, $key, $existing),
                'data' => $s ? $this->publicData($s) : null,
            ];
        }
        $level = $this->level($userId);
        $levels = [];
        foreach ($this->levels() as $n => $def) {
            $levels[] = ['level' => $n, 'name' => $def['name'], 'steps' => $this->stepsForLevel($n), 'done' => $level >= $n];
        }
        return ['level' => $level, 'levels' => $levels, 'steps' => $steps];
    }

    public function publicData(KycStep $s): ?array
    {
        $d = $s->data;
        if (!is_array($d)) {
            return null;
        }
        if (isset($d['card_number'])) {
            $d['card_number'] = Validators::maskCard($d['card_number']);
        }
        unset($d['file_id']);
        return $d;
    }

    /**
     * @param array<string,mixed> $input form fields for form steps
     * @throws ValidationException field problems (HTTP 422 with field messages)
     * @throws KycException        locked step, rate limit, already approved...
     */
    public function submit(int $userId, string $step, array $input, ?UploadedFile $file = null): KycStep
    {
        $type = $this->stepType($step) ?? throw KycException::t('step_unknown', 404);
        $existing = KycStep::where('user_id', $userId)->get()->keyBy('step')->all();
        $current = $existing[$step] ?? null;
        if ($current?->status === KycStep::APPROVED) {
            throw KycException::t('already_approved', 409);
        }
        if ($current?->status === KycStep::NEEDS_REVIEW) {
            throw KycException::t('under_review', 409);
        }
        if ($this->isLocked($userId, $step, $existing)) {
            throw KycException::t('locked', 403);
        }
        $key = 'kyc-submit:' . $userId;
        $limit = (int) config('kyc.rate_limit.submissions_per_hour', 20);
        if ($limit > 0 && RateLimiter::tooManyAttempts($key, $limit)) {
            throw KycException::t('rate_limited', 429);
        }
        RateLimiter::hit($key, 3600);

        $levelBefore = $this->level($userId);
        $unique = null;
        if ($type === 'form') {
            [$data, $unique] = $this->formData($userId, $step, $input);
        } else {
            $file ?? throw ValidationException::withMessages(['file' => __('kyc::messages.file_required')]);
            $stored = $this->vault->store($userId, $step, $type, $file);
            $data = ['file_id' => $stored->id, 'mime' => $stored->mime, 'size' => $stored->size];
        }

        $result = $this->provider->verify($step, $type === 'form' ? $data : $data + ['_file' => true]);

        $row = DB::transaction(function () use ($userId, $step, $data, $unique, $result) {
            return KycStep::updateOrCreate(['user_id' => $userId, 'step' => $step], [
                'status' => $result->status, 'data' => $data, 'unique_hash' => $unique,
                'reject_reason' => $result->reason, 'provider_ref' => $result->ref,
                'approved_at' => $result->status === KycStep::APPROVED ? Carbon::now() : null,
                'reviewed_by' => null, 'reviewed_at' => null,
            ]);
        });
        $this->audit->record('submit', $userId, $step, $userId, ['status' => $result->status]);
        Event::dispatch(new StepSubmitted($row));
        if ($result->status === KycStep::APPROVED) {
            Event::dispatch(new StepApproved($row));
        } elseif ($result->status === KycStep::REJECTED) {
            Event::dispatch(new StepRejected($row));
        }
        $this->fireLevel($userId, $levelBefore);
        return $row;
    }

    /** @return array{0:array,1:?string} [data, unique hash] */
    private function formData(int $userId, string $step, array $in): array
    {
        $err = [];
        switch ($step) {
            case 'mobile_national':
                $mobile = Validators::mobile((string) ($in['mobile'] ?? ''));
                $mobile || $err['mobile'] = __('kyc::messages.mobile_invalid');
                $national = Validators::digits(trim((string) ($in['national_code'] ?? '')));
                Validators::nationalCode($national) || $err['national_code'] = __('kyc::messages.national_invalid');
                if ($err) {
                    break;
                }
                $hash = hash_hmac('sha256', $national, (string) config('app.key'));
                $taken = KycStep::where('step', $step)->where('unique_hash', $hash)->where('user_id', '!=', $userId)
                    ->where('status', '!=', KycStep::REJECTED)->exists();
                if ($taken) {
                    throw ValidationException::withMessages(['national_code' => __('kyc::messages.national_taken')]);
                }
                if (!$this->isAccountMobile($userId, $mobile)) {
                    $this->otp->consume($userId, $mobile, (string) ($in['code'] ?? ''));
                }
                return [['mobile' => $mobile, 'national_code' => $national], $hash];
            case 'profile':
                $name = trim((string) ($in['father_name'] ?? ''));
                (mb_strlen($name) >= 2 && mb_strlen($name) <= 40 && !preg_match('/[\d<>]/u', $name)) || $err['father_name'] = __('kyc::messages.name_invalid');
                $birth = Validators::jalaliDate((string) ($in['birth_date'] ?? ''));
                $birth || $err['birth_date'] = __('kyc::messages.birth_invalid');
                if (!$err) {
                    return [['father_name' => $name, 'birth_date' => $birth], null];
                }
                break;
            case 'card':
                $card = preg_replace('/[\s-]/', '', Validators::digits((string) ($in['card_number'] ?? '')));
                Validators::cardNumber($card) || $err['card_number'] = __('kyc::messages.card_invalid');
                if (!$err) {
                    return [['card_number' => $card], null];
                }
                break;
            default:
                throw KycException::t('step_unknown', 404);
        }
        throw ValidationException::withMessages($err);
    }

    private function isAccountMobile(int $userId, string $mobile): bool
    {
        if (!config('kyc.otp.skip_if_account_mobile')) {
            return false;
        }
        $col = config('kyc.mobile_column');
        $model = config('auth.providers.users.model');
        if (!$col || !$model) {
            return false;
        }
        $u = $model::find($userId);
        return $u && Validators::mobile((string) ($u->{$col} ?? '')) === $mobile;
    }

    public function approve(KycStep $step, ?int $actorId = null): KycStep
    {
        $before = $this->level($step->user_id);
        $step->update(['status' => KycStep::APPROVED, 'reject_reason' => null, 'reviewed_by' => $actorId,
            'reviewed_at' => Carbon::now(), 'approved_at' => Carbon::now()]);
        $this->audit->record('approve', $step->user_id, $step->step, $actorId);
        Event::dispatch(new StepApproved($step));
        $this->fireLevel($step->user_id, $before);
        return $step;
    }

    public function reject(KycStep $step, string $reason, ?int $actorId = null): KycStep
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('kyc::messages.reason_required')]);
        }
        $before = $this->level($step->user_id);
        $step->update(['status' => KycStep::REJECTED, 'reject_reason' => mb_substr($reason, 0, 500),
            'reviewed_by' => $actorId, 'reviewed_at' => Carbon::now(), 'approved_at' => null]);
        $this->audit->record('reject', $step->user_id, $step->step, $actorId, ['reason' => $reason]);
        Event::dispatch(new StepRejected($step));
        $this->fireLevel($step->user_id, $before);
        return $step;
    }

    private function fireLevel(int $userId, int $before): void
    {
        $after = $this->level($userId);
        if ($after !== $before) {
            Event::dispatch(new LevelChanged($userId, $before, $after));
        }
    }

    /** Right-to-erasure: remove everything stored about the user. */
    public function deleteUserData(int $userId, ?int $actorId = null): void
    {
        $this->vault->deleteForUser($userId);
        KycStep::where('user_id', $userId)->delete();
        KycOtp::where('user_id', $userId)->delete();
        $this->audit->record('delete_user_data', $userId, null, $actorId);
    }

    /** Deletes documents of steps approved more than retention_days ago. Returns how many files were removed. */
    public function purgeExpired(): int
    {
        KycOtp::where('expires_at', '<', Carbon::now()->subDay())->delete();
        $days = (int) config('kyc.retention_days', 90);
        if ($days <= 0) {
            return 0;
        }
        $cutoff = Carbon::now()->subDays($days);
        $n = 0;
        KycStep::where('status', KycStep::APPROVED)->where('approved_at', '<', $cutoff)->get()->each(function (KycStep $s) use (&$n) {
            $f = KycFile::where('user_id', $s->user_id)->where('step', $s->step)->first();
            if ($f) {
                $this->vault->delete($f);
                $d = $s->data ?? [];
                unset($d['file_id']);
                $s->update(['data' => $d + ['file_purged' => true]]);
                $this->audit->record('purge_file', $s->user_id, $s->step);
                $n++;
            }
        });
        return $n;
    }
}
