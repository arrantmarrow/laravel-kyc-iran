<?php
declare(strict_types=1);

namespace KycIran\Sms;

use Illuminate\Support\Facades\Log;
use KycIran\Contracts\SmsSender;

/** Default: writes the SMS to the log instead of sending it (so nothing leaves the server by accident). */
final class LogSmsSender implements SmsSender
{
    public function send(string $mobile, string $message): void
    {
        Log::info('[kyc sms] ' . $mobile . ': ' . $message);
    }
}
