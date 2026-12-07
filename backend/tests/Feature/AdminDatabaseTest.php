<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AdminDatabase;
use App\Support\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\DatabaseCreated;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Tests\TenantTestCase;

class AdminDatabaseTest extends TenantTestCase
{
    private const PLATFORM_TOTP_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private function platformToken(): string
    {
        $user = PlatformUser::create(['username' => 'root', 'name' => 'P', 'password' => 'platform-pass-123']);
        $user->forceFill([
            'totp_secret' => Crypt::encryptString(self::PLATFORM_TOTP_SECRET),
            'totp_enabled_at' => now(),
            'totp_last_used_step' => null,
            'totp_recovery_codes' => [],
        ])->save();

        return $this->postJson('/api/platform/v1/auth/login', [
            'username' => 'root',
            'password' => 'platform-pass-123',
            'otp' => Totp::codeAt(self::PLATFORM_TOTP_SECRET, now()->timestamp),
        ])->assertOk()->json('token');
    }

    public function test_firm_db_is_created_and_migrated_with_admin_connection_then_restored(): void
    {
        config([
            'database.connections.sqlite_admin' => config('database.connections.'.(config('database.default') === 'mysql' ? 'mysql_admin' : 'sqlite')),
            'database.admin_connection' => 'sqlite_admin',
        ]);
        $seen = [];
        Event::listen([DatabaseCreated::class, DatabaseMigrated::class], function () use (&$seen) {
            $seen[] = config('tenancy.database.template_tenant_connection');
        });

        $tenant = AdminDatabase::run(fn () => $this->createTenant());

        $this->assertSame(['sqlite_admin', 'sqlite_admin'], $seen);
        $this->assertNull(config('tenancy.database.template_tenant_connection'));
        $this->assertTrue($tenant->run(fn () => \Schema::hasTable('jobs')));
    }

    public function test_without_admin_connection_callback_runs_unchanged(): void
    {
        config(['database.admin_connection' => null]);
        $this->assertSame(42, AdminDatabase::run(fn () => 42));
    }

    public function test_platform_onboarding_creates_working_firm(): void
    {
        $token = $this->platformToken();

        $this->withToken($token)->postJson('/api/platform/v1/tenants', [
            'code' => 'yenifirma', 'name' => 'Yeni Firma', 'admin_username' => 'Patron', 'admin_name' => 'Patron',
            'admin_password' => 'secret-pass-1', 'max_users' => 5, 'max_drivers' => 3, 'timezone' => 'Europe/Istanbul',
        ])->assertCreated();

        try {
            Tenant::findOrFail('yenifirma')->run(function () use ($this): void {
                User::where('username', 'patron')->firstOrFail()->forceFill([
                    'totp_secret' => Crypt::encryptString($this->staffTotpSecret),
                    'totp_enabled_at' => now(),
                    'totp_last_used_step' => null,
                    'totp_recovery_codes' => [],
                ])->save();
            });
            $this->withToken('')->postJson('/api/v1/auth/login', ['username' => 'patron@yenifirma', 'password' => 'secret-pass-1', 'client' => 'mobile', 'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp)]
                ->assertOk()->assertJsonPath('user.role', 'company_admin');
        } finally {
            Tenant::find('yenifirma')?->delete();
        }
    }
}
