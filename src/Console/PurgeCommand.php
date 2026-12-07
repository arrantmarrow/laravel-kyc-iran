<?php
declare(strict_types=1);

namespace KycIran\Console;

use Illuminate\Console\Command;
use KycIran\Services\Kyc;

final class PurgeCommand extends Command
{
    protected $signature = 'kyc:purge';
    protected $description = 'Delete KYC documents older than the retention period and expired OTP codes';

    public function handle(Kyc $kyc): int
    {
        $this->info('Removed ' . $kyc->purgeExpired() . ' file(s).');
        return self::SUCCESS;
    }
}
