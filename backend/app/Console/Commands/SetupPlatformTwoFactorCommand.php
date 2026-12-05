<?php

namespace App\Console\Commands;

use App\Models\PlatformUser;
use App\Support\Totp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SetupPlatformTwoFactorCommand extends Command
{
    protected $signature = 'platform:2fa:setup {username}';
    protected $description = 'Enroll or reset mandatory TOTP two-factor authentication for a platform administrator';

    public function handle(): int
    {
        $username = mb_strtolower(trim((string) $this->argument('username')));
        $user = PlatformUser::where('username', $username)->first();

        if (!$user || !$user->isPlatformAdmin()) {
            $this->error('Aktif platform yöneticisi bulunamadı.');
            return self::FAILURE;
        }

        if ($user->totp_enabled_at && !$this->confirm('Mevcut iki aşamalı doğrulamayı yenilemek istiyor musunuz?', false)) {
            $this->info('İşlem iptal edildi.');
            return self::SUCCESS;
        }

        $secret = Totp::generateSecret();
        $this->newLine();
        $this->info('Authenticator uygulamanızda yeni hesap ekleyin.');
        $this->line('Hesap: Navira ('.$username.')');
        $this->line('Gizli anahtar: '.$secret);
        $this->line('Kurulum URI: '.Totp::provisioningUri('Navira', $username, $secret));
        $this->warn('Gizli anahtarı ve kurtarma kodlarını güvenli tutun; bu ekrandan sonra tekrar gösterilmeyecekler.');
        $this->newLine();

        $code = trim((string) $this->ask('Authenticator uygulamasındaki 6 haneli kod'));
        $step = Totp::verify($secret, $code, now()->timestamp);

        if ($step === null) {
            $this->error('Kod doğrulanamadı. Hiçbir hesap ayarı değiştirilmedi.');
            return self::FAILURE;
        }

        $recoveryCodes = Totp::generateRecoveryCodes();
        DB::transaction(function () use ($user, $secret, $step, $recoveryCodes): void {
            $locked = PlatformUser::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'totp_secret' => Crypt::encryptString($secret),
                'totp_enabled_at' => now(),
                'totp_last_used_step' => $step,
                'totp_recovery_codes' => array_map(static fn (string $code): string => Hash::make($code), $recoveryCodes),
            ])->save();

            DB::table('platform_access_tokens')->where('platform_user_id', $locked->id)->delete();
        });

        $this->newLine();
        $this->info('İki aşamalı doğrulama etkinleştirildi. Mevcut platform oturumları kapatıldı.');
        $this->warn('Kurtarma kodları (her biri yalnızca bir kez kullanılabilir):');
        foreach ($recoveryCodes as $recoveryCode) {
            $this->line($recoveryCode);
        }

        return self::SUCCESS;
    }
}
