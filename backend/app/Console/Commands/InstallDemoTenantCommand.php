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
        $seeder = app(DemoTenantSeeder::class);
        $seeder->seedFirm(DemoTenantSeeder::DEMO_TENANT, 'Navira Demo', DemoTenantSeeder::DEMO_USERS, true);

        $this->info('Demo firması hazır. Giriş: demo@demo / ' . DemoTenantSeeder::PASSWORD);
        $this->line('Veritabanı: ' . Tenant::findOrFail('demo')->database()->getName());

        return self::SUCCESS;
    }
}
