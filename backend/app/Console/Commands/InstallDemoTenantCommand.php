<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Console\Command;

class InstallDemoTenantCommand extends Command
{
    protected $signature = 'demo:install';
    protected $description = 'Ayrı demo tenant veritabanını ve örnek verileri kurar';

    public function handle(): int
    {
        if (app()->environment('production') && blank(env('DEMO_SEED_PASSWORD'))) {
            $this->error('Production demo kurulumu için sunucu ortamında güçlü bir DEMO_SEED_PASSWORD tanımlayın.');
            return self::FAILURE;
        }

        $seeder = app(DemoTenantSeeder::class);
        $seeder->seedFirm(DemoTenantSeeder::DEMO_TENANT, 'Navira Demo', DemoTenantSeeder::DEMO_USERS, true);

        $this->info('Demo firması hazır. Giriş kullanıcı adı: demo@demo');
        $this->warn('Demo parolası (yalnızca bu terminal çıktısında gösterilir): '.$seeder->seedPassword());
        $this->line('Veritabanı: ' . Tenant::findOrFail('demo')->database()->getName());
        $this->warn('Firma yöneticisi ve operatör girişleri için TOTP kurulumu gereklidir.');
        $this->line('Yönetici: php artisan tenant:2fa:setup demo demo');
        $this->line('Operasyon: php artisan tenant:2fa:setup demo operasyon');

        return self::SUCCESS;
    }
}
