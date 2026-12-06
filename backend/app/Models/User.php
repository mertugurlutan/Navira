<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['username', 'name', 'phone', 'password', 'role', 'is_active'];
    protected $hidden = ['password'];
    protected $casts = ['is_active' => 'boolean', 'password' => 'hashed', 'phone' => 'encrypted'];

    // Hangi rol hangi istemciden girebilir. Kural sunucuda uygulanır.
    public const CLIENTS = [
        'greeter' => ['mobile', 'web'],
        'driver' => ['mobile', 'web'],
        'operator' => ['mobile', 'web'],
        'company_admin' => ['mobile', 'web'],
    ];

    public function canUseClient(string $client): bool
    {
        return in_array($client, self::CLIENTS[$this->role] ?? [], true);
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['operator', 'company_admin'], true);
    }

    public function driver()
    {
        return $this->hasOne(Driver::class);
    }
}
