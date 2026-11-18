<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_db_seed_creates_demo_firms_and_is_idempotent(): void
    {
        try {
            $this->seed();
            $this->seed();

            $this->assertSame(['akdeniz', 'lara'], Tenant::orderBy('id')->pluck('id')->all());
            $roles = Tenant::find('akdeniz')->run(fn () => User::orderBy('id')->pluck('role')->all());
            $this->assertSame(['company_admin', 'operator', 'driver', 'driver'], $roles);

            $this->postJson('/api/v1/auth/login', ['username' => 'yonetici@akdeniz', 'password' => DemoTenantSeeder::PASSWORD, 'client' => 'web'])
                ->assertOk()->assertJsonPath('user.role', 'company_admin');
        } finally {
            Tenant::all()->each->delete();
        }
    }

    public function test_seeder_refuses_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(\RuntimeException::class);
        (new \Database\Seeders\DatabaseSeeder())->setContainer($this->app)->run();
    }
}
