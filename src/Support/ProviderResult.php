<?php
declare(strict_types=1);

namespace KycIran\Support;

final class ProviderResult
{
    private function __construct(public readonly string $status, public readonly ?string $reason, public readonly ?string $ref)
    {
    }

    public static function approved(?string $ref = null): self { return new self('approved', null, $ref); }
    public static function rejected(string $reason, ?string $ref = null): self { return new self('rejected', $reason, $ref); }
    public static function review(?string $ref = null): self { return new self('needs_review', null, $ref); }
}
