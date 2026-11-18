<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Throwable;

class CreateTenantCommand extends Command
{
    protected $signature = 'tenants:onboard
        {code : Lowercase firm code, e.g. acme}
        {name : Firm display name}
        {username : First administrator username}
        {adminName : First administrator full name}
        {--max-drivers=10 : Maximum active drivers}
        {--max-users=20 : Maximum active user accounts across all firm roles}
        {--timezone=Europe/Istanbul : IANA timezone}';

    protected $description = 'Create an isolated firm database and its first administrator';

    public function handle(): int
    {
        $code = strtolower(trim((string) $this->argument('code')));
        $username = strtolower(trim((string) $this->argument('username')));
        $adminName = trim((string) $this->argument('adminName'));
        $timezone = (string) $this->option('timezone');
        $maxDrivers = (int) $this->option('max-drivers');
        $maxUsers = (int) $this->option('max-users');

        $validator = Validator::make([
            'code' => $code,
            'name' => trim((string) $this->argument('name')),
            'username' => $username,
            'adminName' => $adminName,
            'maxDrivers' => $maxDrivers,
            'maxUsers' => $maxUsers,
            'timezone' => $timezone,
        ], [
            'code' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{0,48}[a-z0-9]$/'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', ...\App\Support\AccountRules::username()],
            'adminName' => ['required', 'string', 'max:120'],
            'maxDrivers' => ['required', 'integer', 'min:1', 'max:10000'],
            'maxUsers' => ['required', 'integer', 'min:1', 'max:10000'],
            'timezone' => ['required', 'timezone'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        if (Tenant::query()->whereKey($code)->exists()) {
            $this->error("Firma kodu '{$code}' zaten kullanılıyor.");
            return self::FAILURE;
        }

        $password = $this->secret('İlk yönetici için geçici şifreyi girin');
        $confirmation = $this->secret('Şifreyi tekrar girin');
        if (!$password || !hash_equals($password, (string) $confirmation) || strlen($password) < 8) {
            $this->error('Şifreler eşleşmeli ve en az 8 karakter olmalı.');
            return self::FAILURE;
        }

        try {
            // TenantCreated pipeline creates the database and runs tenant migrations synchronously.
            $tenant = \App\Support\AdminDatabase::run(fn () => Tenant::create([
                'id' => $code,
                'name' => trim((string) $this->argument('name')),
                'status' => 'active',
                'plan' => 'basic',
                'max_drivers' => $maxDrivers,
                'max_users' => $maxUsers,
                'timezone' => $timezone,
            ]));

            $tenant->run(function () use ($username, $adminName, $password): void {
                User::create([
                    'username' => $username,
                    'name' => $adminName,
                    'password' => $password,
                    'role' => 'company_admin',
                    'is_active' => true,
                ]);
            });
        } catch (Throwable $exception) {
            try {
                \App\Support\AdminDatabase::run(fn () => Tenant::query()->whereKey($code)->first()?->delete());
            } catch (Throwable $cleanupException) {
                report($cleanupException);
                $this->warn('Firma kaydı temizlenemedi; merkezi tenants tablosu ve veritabanı adını elle kontrol edin.');
            }

            report($exception);
            $this->error('Firma kurulamadı. Oluşturma işlemi geri alınmaya çalışıldı; Laravel loglarını kontrol edin.');
            return self::FAILURE;
        }

        $this->info("Firma hazır: {$code}");
        $this->line("Yönetici girişi: {$username}@{$code}");
        $this->line('Geçici şifre ekranda gösterilmedi; parolayı güvenli kanaldan yeni yöneticiye iletin.');

        return self::SUCCESS;
    }
}
