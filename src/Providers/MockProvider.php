<?php
declare(strict_types=1);

namespace KycIran\Providers;

use KycIran\Contracts\Provider;
use KycIran\Support\ProviderResult;

/** For demos and tests: form steps are approved automatically, documents still go to an admin. */
final class MockProvider implements Provider
{
    public function verify(string $step, array $data): ProviderResult
    {
        return isset($data['_file']) ? ProviderResult::review('mock') : ProviderResult::approved('mock');
    }
}
