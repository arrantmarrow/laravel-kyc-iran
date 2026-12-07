<?php
declare(strict_types=1);

namespace KycIran\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use KycIran\Contracts\SmsSender;
use KycIran\Models\KycOtp;
use KycIran\Support\KycException;
use KycIran\Support\Validators;

final class OtpService
{
    public function __construct(private SmsSender $sms)
    {
    }

    private function hash(int $userId, string $mobile, string $code): string
    {
        return hash_hmac('sha256', $userId . '|' . $mobile . '|' . $code, (string) config('app.key'));
    }

    /** @return int seconds until the code expires */
    public function send(int $userId, string $mobileInput): int
    {
        $mobile = Validators::mobile($mobileInput) ?? throw ValidationException::withMessages(['mobile' => __('kyc::messages.mobile_invalid')]);
        $ttl = (int) config('kyc.otp.ttl', 300);
        $wait = (int) config('kyc.otp.resend_after', 60);
        $last = KycOtp::where('user_id', $userId)->where('mobile', $mobile)->whereNull('verified_at')->latest('id')->first();
        if ($last && $last->created_at->gt(Carbon::now()->subSeconds($wait))) {
            throw KycException::t('otp_wait', 429);
        }
        // Cap SMS per user per hour so the endpoint cannot be used to spam other people's numbers.
        $key = 'kyc-otp:' . $userId;
        $cap = (int) config('kyc.otp.sends_per_hour', 5);
        if ($cap > 0 && RateLimiter::tooManyAttempts($key, $cap)) {
            throw KycException::t('rate_limited', 429);
        }
        RateLimiter::hit($key, 3600);
        KycOtp::where('user_id', $userId)->whereNull('verified_at')->delete();
        $code = (string) random_int(100000, 999999);
        KycOtp::create([
            'user_id' => $userId, 'mobile' => $mobile, 'code_hash' => $this->hash($userId, $mobile, $code),
            'expires_at' => Carbon::now()->addSeconds($ttl),
        ]);
        $tpl = (string) config('kyc.notify.messages.otp', '');
        $this->sms->send($mobile, strtr($tpl ?: ':code', [':code' => $code, ':minutes' => (string) max(1, intdiv($ttl, 60))]));
        return $ttl;
    }

    /** Checks and consumes the code (single use). Throws on any problem. */
    public function consume(int $userId, string $mobile, string $code): void
    {
        $otp = KycOtp::where('user_id', $userId)->where('mobile', $mobile)->whereNull('verified_at')
            ->where('expires_at', '>', Carbon::now())->latest('id')->first();
        if (!$otp) {
            throw ValidationException::withMessages(['code' => __('kyc::messages.otp_none')]);
        }
        if ($otp->attempts >= (int) config('kyc.otp.max_attempts', 5)) {
            $otp->delete();
            throw ValidationException::withMessages(['code' => __('kyc::messages.otp_attempts')]);
        }
        $given = $this->hash($userId, $mobile, Validators::digits(trim($code)));
        if (!hash_equals($otp->code_hash, $given)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages(['code' => __('kyc::messages.otp_wrong')]);
        }
        $otp->update(['verified_at' => Carbon::now()]);
    }
}
