<?php
declare(strict_types=1);

namespace KycIran\Models;

use Illuminate\Database\Eloquent\Model;

class KycFile extends Model
{
    protected $table = 'kyc_files';
    protected $guarded = [];
    protected $hidden = ['path'];
}
