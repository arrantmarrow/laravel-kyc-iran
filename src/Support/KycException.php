<?php
declare(strict_types=1);

namespace KycIran\Support;

use RuntimeException;

/** A business-rule failure (locked step, rate limit...). The built-in controllers answer it with HTTP 422/429. */
final class KycException extends RuntimeException
{
    public static function t(string $key, int $status = 422, array $replace = []): self
    {
        return new self(__('kyc::messages.' . $key, $replace), $status);
    }
}
