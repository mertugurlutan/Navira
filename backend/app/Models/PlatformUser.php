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
    protected $hidden = ['password', 'totp_secret', 'totp_recovery_codes'];
    protected $casts = [
        'is_active' => 'boolean',
        'password' => 'hashed',
        'totp_enabled_at' => 'datetime',
        'totp_last_used_step' => 'integer',
        'totp_recovery_codes' => 'array',
    ];
}
