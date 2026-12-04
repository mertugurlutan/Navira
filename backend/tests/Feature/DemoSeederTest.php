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

            $this->assertSame(['akdeniz', 'demo', 'lara'], Tenant::orderBy('id')->pluck('id')->all());
            $demoUsers = Tenant::find('demo')->run(fn () => User::orderBy('username')->pluck('username')->all());
            $this->assertSame(['demo', 'operasyon', 'sofor1', 'sofor2'], $demoUsers);
            $this->postJson('/api/v1/auth/login', ['username' => 'demo@demo', 'password' => DemoTenantSeeder::PASSWORD, 'client' => 'web'])
                ->assertOk()->assertJsonPath('tenant.code', 'demo');
            $this->postJson('/api/v1/auth/login', ['username' => 'demo@demo', 'password' => DemoTenantSeeder::PASSWORD, 'client' => 'mobile'])
                ->assertOk()->assertJsonPath('tenant.code', 'demo');
            $sampleJobs = Tenant::find('demo')->run(fn () => \App\Models\Job::where('code', 'like', 'DEMO-%')->count());
            $this->assertSame(3, $sampleJobs);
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
