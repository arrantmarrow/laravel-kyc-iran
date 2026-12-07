<?php
declare(strict_types=1);

namespace KycIran\Tests\Stubs;

use KycIran\Contracts\SmsSender;

final class RecordingSms implements SmsSender
{
    public static array $sent = [];

    public function send(string $mobile, string $message): void
    {
        self::$sent[] = [$mobile, $message];
    }

    public static function lastCode(): ?string
    {
        foreach (array_reverse(self::$sent) as [, $m]) {
            if (preg_match('/(\d{6})/', $m, $x)) {
                return $x[1];
            }
        }
        return null;
    }
}
