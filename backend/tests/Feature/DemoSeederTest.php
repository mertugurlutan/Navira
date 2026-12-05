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
        $password = 'test-only-demo-password-48';
        putenv('DEMO_SEED_PASSWORD='.$password);
        $_ENV['DEMO_SEED_PASSWORD'] = $password;
        $_SERVER['DEMO_SEED_PASSWORD'] = $password;

        try {
            $this->seed();
            $this->seed();

            $this->assertSame(['akdeniz', 'demo', 'lara'], Tenant::orderBy('id')->pluck('id')->all());
            $demoUsers = Tenant::find('demo')->run(fn () => User::orderBy('username')->pluck('username')->all());
            $this->assertSame(['demo', 'operasyon', 'sofor1', 'sofor2'], $demoUsers);
            $this->postJson('/api/v1/auth/login', ['username' => 'demo@demo', 'password' => $password, 'client' => 'web'])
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
            putenv('DEMO_SEED_PASSWORD');
            unset($_ENV['DEMO_SEED_PASSWORD'], $_SERVER['DEMO_SEED_PASSWORD']);
        }
    }

    public function test_production_demo_install_requires_an_explicit_password(): void
    {
        putenv('DEMO_SEED_PASSWORD');
        unset($_ENV['DEMO_SEED_PASSWORD'], $_SERVER['DEMO_SEED_PASSWORD']);
        $this->app['env'] = 'production';

        $this->artisan('demo:install')->assertExitCode(1);
    }

    public function test_seeder_refuses_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(\RuntimeException::class);
        (new \Database\Seeders\DatabaseSeeder())->setContainer($this->app)->run();
    }
}
