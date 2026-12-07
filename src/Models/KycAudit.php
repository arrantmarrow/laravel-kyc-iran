<?php
declare(strict_types=1);

namespace KycIran\Models;

use Illuminate\Database\Eloquent\Model;

class KycAudit extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'kyc_audits';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
