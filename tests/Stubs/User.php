<?php
declare(strict_types=1);

namespace KycIran\Tests\Stubs;

use Illuminate\Foundation\Auth\User as Authenticatable;
use KycIran\Traits\HasKyc;

class User extends Authenticatable
{
    use HasKyc;
    protected $guarded = [];
    protected $table = 'users';
}
