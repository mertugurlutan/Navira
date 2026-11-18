<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class PlatformUser extends Authenticatable
{
    protected $table = 'platform_users';
    protected $fillable = ['username', 'name', 'password', 'is_active'];
    protected $hidden = ['password'];
    protected $casts = ['is_active' => 'boolean', 'password' => 'hashed'];
}
