<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Totp;
use App\Support\TenantStaffTotpEnrollment;
use Illuminate\Console\Command;

class SetupTenantStaffTwoFactorCommand extends Command
{
    protected $signature = 'tenant:2fa:setup {tenant} {username}';
    protected $description = 'Enroll or reset mandatory TOTP two-factor authentication for a company administrator or operator';

    public function handle(): int
    {
        $tenant = Tenant::find((string) $this->argument('tenant'));
        if (!$tenant || !$tenant->isActive()) {
            $this->error('Aktif firma bulunamadı.');
            return self::FAILURE;
        }

        tenancy()->initialize($tenant);
        try {
            $username = mb_strtolower(trim((string) $this->argument('username')));
            $user = User::where('username', $username)->first();
            if (!$user || !$user->is_active || !$user->isStaff()) {
                $this->error('Etkin firma yöneticisi veya operatör bulunamadı.');
                return self::FAILURE;
            }

            if ($user->totp_enabled_at && !$this->confirm('Mevcut iki aşamalı doğrulamayı sıfırlamak istiyor musunuz?', false)) {
                $this->info('İşlem iptal edildi.');
                return self::SUCCESS;
            }

            $secret = Totp::generateSecret();
            $this->newLine();
            $this->info('Authenticator uygulamanızda yeni hesap ekleyin.');
            $this->line('Firma: '.$tenant->name.' ('.$tenant->id.')');
            $this->line('Hesap: '.$username);
            $this->line('Gizli anahtar: '.$secret);
            $this->line('Kurulum URI: '.Totp::provisioningUri('Navira', $username.'@'.$tenant->id, $secret));
            $this->warn('Gizli anahtar ve kurtarma kodları bu işlemden sonra tekrar gösterilmeyecek.');
            $this->newLine();

            $code = trim((string) $this->ask('Authenticator uygulamasındaki 6 haneli kod'));
            $recoveryCodes = Totp::generateRecoveryCodes();
            if (!app(TenantStaffTotpEnrollment::class)->enroll($user, $secret, $code, $recoveryCodes)) {
                $this->error('Kod doğrulanamadı veya hesap değişti. Hiçbir ayar değiştirilmedi.');
                return self::FAILURE;
            }

            $this->newLine();
            $this->info('İki aşamalı doğrulama etkinleştirildi. Kullanıcının mevcut oturumları kapatıldı.');
            $this->warn('Tek kullanımlık kurtarma kodları:');
            foreach ($recoveryCodes as $recoveryCode) {
                $this->line($recoveryCode);
            }

            return self::SUCCESS;
        } finally {
            tenancy()->end();
        }
    }
}
