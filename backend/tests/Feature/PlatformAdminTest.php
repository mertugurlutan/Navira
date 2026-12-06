<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    private const TOTP_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private function createAdmin(array $overrides = []): PlatformUser
    {
        $attributes = array_merge([
            'username' => 'root',
            'name' => 'Platform Admin',
            'password' => 'platform-pass-123',
        ], $overrides);

        $totp = array_intersect_key($attributes, array_flip([
            'totp_secret', 'totp_enabled_at', 'totp_last_used_step', 'totp_recovery_codes',
        ]));
        $user = PlatformUser::create(array_diff_key($attributes, $totp));

        if ($totp) {
            $user->forceFill($totp)->save();
        }

        return $user->fresh();
    }

    private function login(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/platform/v1/auth/login', array_merge([
            'username' => 'root',
            'password' => 'platform-pass-123',
            'otp' => Totp::codeAt(self::TOTP_SECRET, now()->timestamp),
        ], $overrides));
    }

    private function createEnrolledAdmin(array $overrides = []): PlatformUser
    {
        return $this->createAdmin(array_merge([
            'totp_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'totp_enabled_at' => now()->subMinute(),
            'totp_last_used_step' => null,
            'totp_recovery_codes' => [],
        ], $overrides));
    }

    public function test_new_platform_user_gets_the_single_admin_role(): void
    {
        $user = $this->createEnrolledAdmin();

        $this->assertSame(PlatformUser::ROLE_ADMIN, $user->fresh()->role);
        $this->login()->assertOk()->assertJsonPath('user.role', 'platform_admin');
    }

    public function test_platform_login_requires_enrolled_two_factor_authentication(): void
    {
        $this->createAdmin();

        $this->postJson('/api/platform/v1/auth/login', [
            'username' => 'root',
            'password' => 'platform-pass-123',
            'otp' => '123456',
        ])->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
    }

    public function test_invalid_totp_code_cannot_create_a_platform_session(): void
    {
        $this->createEnrolledAdmin();

        $staleCode = Totp::codeAt(self::TOTP_SECRET, now()->timestamp - 120);
        $this->login(['otp' => $staleCode])->assertUnauthorized();
        $this->assertSame(0, DB::table('platform_access_tokens')->count());
    }

    public function test_totp_code_cannot_be_replayed(): void
    {
        $this->createEnrolledAdmin();
        $code = Totp::codeAt(self::TOTP_SECRET, now()->timestamp);

        $this->login(['otp' => $code])->assertOk();
        $this->login(['otp' => $code])->assertUnauthorized();
        $this->assertSame(1, DB::table('platform_access_tokens')->count());
    }

    public function test_recovery_code_is_consumed_after_one_successful_login(): void
    {
        $this->createEnrolledAdmin([
            'totp_recovery_codes' => [Hash::make('ABCDE-12345')],
        ]);

        $this->login(['otp' => null, 'recovery_code' => 'abcde-12345'])->assertOk();
        $this->login(['otp' => null, 'recovery_code' => 'ABCDE-12345'])->assertUnauthorized();
        $this->assertSame(1, DB::table('platform_access_tokens')->count());
    }

    public function test_unknown_role_cannot_log_in_or_use_token(): void
    {
        $user = $this->createEnrolledAdmin();
        $token = $this->login()->json('token');
        $user->update(['role' => 'viewer']);

        $this->login()->assertStatus(401);
        $this->withToken($token)->getJson('/api/platform/v1/tenants')->assertStatus(401);
    }

    public function test_firm_token_is_not_accepted_on_platform_api(): void
    {
        $this->withToken('akdeniz~1|abc')->getJson('/api/platform/v1/tenants')->assertStatus(401);
    }

    public function test_platform_password_reset_revokes_old_sessions(): void
    {
        $user = $this->createEnrolledAdmin();
        $token = $this->login()->assertOk()->json('token');

        $this->artisan('platform:password-reset', ['username' => 'ROOT'])
            ->expectsQuestion('Yeni platform yöneticisi parolası (en az 12 karakter)', 'new-platform-pass-123')
            ->expectsQuestion('Parolayı tekrar girin', 'new-platform-pass-123')
            ->assertSuccessful();

        $user = PlatformUser::where('username', 'root')->firstOrFail();
        $this->assertTrue(Hash::check('new-platform-pass-123', $user->password));
        $this->assertSame(0, DB::table('platform_access_tokens')->where('platform_user_id', $user->id)->count());
        $this->withToken($token)->getJson('/api/platform/v1/tenants')->assertUnauthorized();
    }

    public function test_platform_admin_cannot_call_tenant_greeter_routes(): void
    {
        $this->createEnrolledAdmin();
        $token = $this->login()->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/platform/v1/greeter/jobs')->assertNotFound();
        $this->withToken($token)->postJson('/api/platform/v1/greeter/jobs/1/greet')->assertNotFound();
        $this->withToken($token)->getJson('/api/platform/v1/workspace/greeters')->assertNotFound();
        $this->withToken($token)->getJson('/api/platform/v1/workspace/jobs/1/greeter')->assertNotFound();
        $this->withToken($token)->putJson('/api/platform/v1/workspace/jobs/1/greeter', ['greeter_user_id' => 1])->assertNotFound();

        $this->withToken($token)->getJson('/api/platform/v1/tenants')->assertOk();
    }

    public function test_platform_token_is_not_accepted_by_tenant_api(): void
    {
        $this->createEnrolledAdmin();
        $token = $this->login()->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/greeter/jobs')->assertUnauthorized();
    }
    public function test_platform_login_is_limited_per_account_across_different_ips(): void
    {
        $this->createAdmin();

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])
                ->postJson('/api/platform/v1/auth/login', [
                    'username' => 'root',
                    'password' => 'wrong-password',
                    'otp' => '000000',
                ])->assertUnauthorized();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->postJson('/api/platform/v1/auth/login', [
                'username' => 'ROOT',
                'password' => 'wrong-password',
                'otp' => '000000',
            ])->assertTooManyRequests();
    }

    public function test_platform_tenant_and_admin_reads_are_audited(): void
    {
        $this->createEnrolledAdmin();
        $token = $this->login()->assertOk()->json('token');

        \App\Models\Tenant::create([
            'id' => 'audit-demo',
            'name' => 'Audit Demo',
            'status' => 'active',
            'plan' => 'basic',
            'max_drivers' => 10,
            'max_users' => 10,
            'timezone' => 'Europe/Istanbul',
        ]);

        $this->withToken($token)->getJson('/api/platform/v1/tenants')->assertOk();
        $this->withToken($token)->getJson('/api/platform/v1/tenants/audit-demo/admins')->assertOk();

        $logs = DB::table('platform_data_access_logs')->orderBy('action')->get();
        $this->assertCount(2, $logs);
        $this->assertSame(['platform_tenant_admin_list', 'platform_tenant_list'], $logs->pluck('action')->all());
        $this->assertSame('tenant_id:audit-demo', $logs->firstWhere('action', 'platform_tenant_admin_list')->detail);
        $this->assertGreaterThanOrEqual(1, (int) $logs->firstWhere('action', 'platform_tenant_list')->record_count);
    }
}
