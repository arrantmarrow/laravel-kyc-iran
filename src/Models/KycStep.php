<?php
declare(strict_types=1);

namespace KycIran\Models;

use Illuminate\Database\Eloquent\Model;

class KycStep extends Model
{
    public const NEEDS_REVIEW = 'needs_review';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $table = 'kyc_steps';
    protected $guarded = [];
    protected $hidden = ['data', 'unique_hash'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime'];
    }
}
