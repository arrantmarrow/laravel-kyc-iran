<?php
declare(strict_types=1);

namespace KycIran\Contracts;

use KycIran\Support\ProviderResult;

interface Provider
{
    /**
     * Decide a freshly submitted step. $data holds the submitted fields (plain values; for media steps: file info).
     * Return ProviderResult::review() to send it to a human admin.
     */
    public function verify(string $step, array $data): ProviderResult;
}
