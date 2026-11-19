<?php

namespace App\Console\Commands;

use App\Models\PlatformUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResetPlatformAdminPasswordCommand extends Command
{
    protected $signature = 'platform:password-reset {username}';
    protected $description = 'Reset a platform administrator password and revoke all active platform sessions';

    public function handle(): int
    {
        $username = mb_strtolower(trim((string) $this->argument('username')));
        $user = PlatformUser::where('username', $username)->first();
        if (!$user) {
            $this->error('Bu kullanıcı adına sahip platform yöneticisi bulunamadı.');
            return self::FAILURE;
        }

        $password = $this->secret('Yeni platform yöneticisi parolası (en az 12 karakter)');
        $confirm = $this->secret('Parolayı tekrar girin');
        if (!$password || strlen($password) < 12 || !hash_equals($password, (string) $confirm)) {
            $this->error('Parolalar eşleşmeli ve en az 12 karakter olmalı.');
            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $password): void {
            $user->forceFill(['password' => $password])->save();
            DB::table('platform_access_tokens')->where('platform_user_id', $user->id)->delete();
        });

        $this->info("Platform yöneticisi parolası yenilendi; eski oturumlar kapatıldı: {$username}");
        return self::SUCCESS;
    }
}
