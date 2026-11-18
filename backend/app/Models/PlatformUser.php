<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class PlatformUser extends Authenticatable
{
    protected $table = 'platform_users';
    /** The only platform role: full access to firm management. Firm roles live in tenant DBs. */
    public const ROLE_ADMIN = 'platform_admin';

    protected $fillable = ['username', 'name', 'password', 'is_active', 'role'];
    protected $attributes = ['role' => self::ROLE_ADMIN];

    public function isPlatformAdmin(): bool
    {
        return $this->is_active && $this->role === self::ROLE_ADMIN;
    }
    protected $hidden = ['password'];
    protected $casts = ['is_active' => 'boolean', 'password' => 'hashed'];
}
