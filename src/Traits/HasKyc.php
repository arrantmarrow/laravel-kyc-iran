<?php
declare(strict_types=1);

namespace KycIran\Traits;

use KycIran\Services\Kyc;

/** Add to your User model: $user->kycLevel(), $user->kycStatus(). */
trait HasKyc
{
    public function kycLevel(): int
    {
        return app(Kyc::class)->level((int) $this->getKey());
    }

    public function kycStatus(): array
    {
        return app(Kyc::class)->status((int) $this->getKey());
    }
}
