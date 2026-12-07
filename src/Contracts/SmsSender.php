<?php
declare(strict_types=1);

namespace KycIran\Contracts;

interface SmsSender
{
    /** Send a plain SMS to an Iranian mobile like 09123456789. Throw on failure. */
    public function send(string $mobile, string $message): void;
}
