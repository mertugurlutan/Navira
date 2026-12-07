<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use App\Support\Totp;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    private function enroll(Tenant $tenant, string $username): string
    {
        $secret = Totp::generateSecret();
        $tenant->run(function () use ($username, $secret): void {
            User::where('username', $username)->firstOrFail()->forceFill([
                'totp_secret' => Crypt::encryptString($secret),
                'totp_enabled_at' => now(),
                'totp_last_used_step' => null,
                'totp_recovery_codes' => [],
            ])->save();
        });
        return $secret;
    }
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
            $demoSecret = $this->enroll(Tenant::findOrFail('demo'), 'demo');
            $akdenizSecret = $this->enroll(Tenant::findOrFail('akdeniz'), 'yonetici');
            $this->postJson('/api/v1/auth/login', ['username' => 'demo@demo', 'password' => $password, 'client' => 'web', 'otp' => Totp::codeAt($demoSecret, now()->timestamp)])
                ->assertOk()->assertJsonPath('tenant.code', 'demo');
            Carbon::setTestNow(now()->addSeconds(30));
            $this->postJson('/api/v1/auth/login', ['username' => 'demo@demo', 'password' => $password, 'client' => 'mobile', 'otp' => Totp::codeAt($demoSecret, now()->timestamp)])
                ->assertOk()->assertJsonPath('tenant.code', 'demo');
            $sampleJobs = Tenant::find('demo')->run(fn () => \App\Models\Job::where('code', 'like', 'DEMO-%')->count());
            $this->assertSame(3, $sampleJobs);
            $roles = Tenant::find('akdeniz')->run(fn () => User::orderBy('id')->pluck('role')->all());
            $this->assertSame(['company_admin', 'operator', 'driver', 'driver'], $roles);

            $this->postJson('/api/v1/auth/login', ['username' => 'yonetici@akdeniz', 'password' => $password, 'client' => 'web', 'otp' => Totp::codeAt($akdenizSecret, now()->timestamp)])
                ->assertOk()->assertJsonPath('user.role', 'company_admin');
        } finally {
            Carbon::setTestNow();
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
