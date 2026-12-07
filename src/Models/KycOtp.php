<?php
declare(strict_types=1);

namespace KycIran\Models;

use Illuminate\Database\Eloquent\Model;

class KycOtp extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'kyc_otps';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'verified_at' => 'datetime'];
    }
}
