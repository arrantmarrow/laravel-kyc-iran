<?php
declare(strict_types=1);

namespace KycIran\Providers;

use KycIran\Contracts\Provider;
use KycIran\Support\ProviderResult;

/** Every step waits for an admin. */
final class ManualProvider implements Provider
{
    public function verify(string $step, array $data): ProviderResult
    {
        return ProviderResult::review();
    }
}
