<?php
declare(strict_types=1);

namespace KycIran\Listeners;

use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use KycIran\Contracts\SmsSender;
use KycIran\Events\LevelChanged;
use KycIran\Events\StepRejected;
use KycIran\Events\StepSubmitted;
use KycIran\Models\KycStep;
use KycIran\Support\Validators;

/** SMS to the user (level up, rejection) and to admins (a step waits for review). Never breaks the main flow. */
final class Notifier
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(StepSubmitted::class, [$this, 'onSubmitted']);
        $events->listen(StepRejected::class, [$this, 'onRejected']);
        $events->listen(LevelChanged::class, [$this, 'onLevel']);
    }

    private function msg(string $key, array $r = []): string
    {
        return strtr((string) config("kyc.notify.messages.$key", ''), $r);
    }

    private function safe(string $mobile, string $text): void
    {
        if ($text === '') {
            return;
        }
        try {
            app(SmsSender::class)->send($mobile, $text);
        } catch (\Throwable $e) {
            Log::warning('[kyc] sms failed: ' . $e->getMessage());
        }
    }

    private function userMobile(int $userId): ?string
    {
        $step = KycStep::where('user_id', $userId)->where('step', 'mobile_national')->first();
        $m = is_array($step?->data) ? ($step->data['mobile'] ?? null) : null;
        if ($m) {
            return $m;
        }
        $col = config('kyc.mobile_column');
        $model = config('auth.providers.users.model');
        $u = ($col && $model) ? $model::find($userId) : null;
        return $u ? Validators::mobile((string) ($u->{$col} ?? '')) : null;
    }

    public function onSubmitted(StepSubmitted $e): void
    {
        if (!config('kyc.notify.enabled') || $e->step->status !== KycStep::NEEDS_REVIEW) {
            return;
        }
        if (!Cache::add('kyc:admin-notified:' . $e->step->user_id, 1, 600)) {
            return;   // at most one admin SMS per user per 10 minutes
        }
        foreach ((array) config('kyc.notify.admin_mobiles', []) as $m) {
            $this->safe((string) $m, $this->msg('admin_review'));
        }
    }

    public function onRejected(StepRejected $e): void
    {
        if (!config('kyc.notify.enabled') || !($m = $this->userMobile($e->step->user_id))) {
            return;
        }
        $this->safe($m, $this->msg('step_rejected', [':step' => $e->step->step, ':reason' => (string) $e->step->reject_reason]));
    }

    public function onLevel(LevelChanged $e): void
    {
        if (!config('kyc.notify.enabled') || $e->to <= $e->from || !($m = $this->userMobile($e->userId))) {
            return;
        }
        $name = (string) (config("kyc.levels.{$e->to}.name") ?? $e->to);
        $this->safe($m, $this->msg('level_up', [':level' => $name]));
    }
}
