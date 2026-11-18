<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * The central database has no application users; real firms are created with
 * `tenants:onboard` or the platform panel. `db:seed` only loads local demo data.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo verisi yalnız local/testing ortamında yüklenebilir.');
        }

        $this->call(DemoTenantSeeder::class);
    }
}
