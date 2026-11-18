<?php

namespace App\Console\Commands;

use App\Models\PlatformUser;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'platform:admin {username} {name}';
    protected $description = 'Create an administrator for the central firm-management panel';

    public function handle(): int
    {
        $username = mb_strtolower(trim((string) $this->argument('username')));
        $name = trim((string) $this->argument('name'));
        if (!preg_match(\App\Support\AccountRules::USERNAME_PATTERN, $username) || $name === '' || mb_strlen($name) > 120) {
            $this->error('Kullanıcı adı veya ad geçersiz.');
            return self::FAILURE;
        }
        if (PlatformUser::where('username', $username)->exists()) {
            $this->error('Platform kullanıcı adı zaten kullanılıyor.');
            return self::FAILURE;
        }
        $password = $this->secret('Platform yöneticisi parolası (en az 12 karakter)');
        $confirm = $this->secret('Parolayı tekrar girin');
        if (!$password || strlen($password) < 12 || !hash_equals($password, (string) $confirm)) {
            $this->error('Parolalar eşleşmeli ve en az 12 karakter olmalı.');
            return self::FAILURE;
        }
        PlatformUser::create(['username' => $username, 'name' => $name, 'password' => $password, 'is_active' => true]);
        $this->info("Platform yöneticisi oluşturuldu: {$username}");
        return self::SUCCESS;
    }
}
