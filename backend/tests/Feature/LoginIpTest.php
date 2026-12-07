<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use App\Support\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Carbon;
use Tests\TenantTestCase;

class LoginIpTest extends TenantTestCase
{
    private const PLATFORM_TOTP_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private function platformToken(): string
    {
        $user = PlatformUser::create(['username' => 'root', 'name' => 'Platform', 'password' => 'platform-pass-123', 'is_active' => true]);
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

    private function loginFrom(string $ip, string $username, string $client = 'web')
    {
        Carbon::setTestNow(now()->addSeconds(30));
        $this->app['auth']->forgetGuards();
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login', [
            'username' => $username.'@'.$this->tenant->id, 'password' => 'secret-pass-1', 'client' => $client,
            'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp),
            'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp),
        ]);
    }

    public function test_staff_web_login_is_limited_to_two_ips(): void
    {
        $this->makeUser('operator', ['username' => 'ops']);

        $this->loginFrom('10.0.0.1', 'ops')->assertOk();
        $this->loginFrom('10.0.0.2', 'ops')->assertOk();
        $this->loginFrom('10.0.0.1', 'ops')->assertOk();
        $this->loginFrom('10.0.0.3', 'ops')->assertStatus(403)->assertJsonPath('code', 'ip_not_allowed');
    }

    public function test_web_token_cannot_be_used_from_unbound_ip(): void
    {
        $this->makeUser('operator', ['username' => 'ops']);
        $token = $this->loginFrom('10.0.0.1', 'ops')->json('token');

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->withToken($token)->getJson('/api/v1/me')
            ->assertStatus(403)->assertJsonPath('code', 'ip_not_allowed');
    }

    public function test_drivers_and_mobile_clients_are_exempt(): void
    {
        $this->makeUser('driver', ['username' => 'sofor']);
        $this->makeUser('operator', ['username' => 'ops']);

        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->loginFrom($ip, 'sofor')->assertOk();
            $this->loginFrom($ip, 'ops', 'mobile')->assertOk();
        }
    }

    public function test_company_admin_resets_ips_and_web_sessions(): void
    {
        $admin = $this->makeUser('company_admin');
        $ops = $this->makeUser('operator', ['username' => 'ops']);
        $this->loginFrom('10.0.0.1', 'ops');
        $this->loginFrom('10.0.0.2', 'ops');

        $this->actingAsTenantUser($admin, 'mobile')->getJson("/api/v1/company/users/{$ops->id}/login-ips")->assertJsonCount(2, 'data');
        $this->deleteJson("/api/v1/company/users/{$ops->id}/login-ips")->assertOk();

        $this->assertSame(0, $this->inTenant(fn () => $ops->tokens()->where('name', 'web')->count()));
        $this->loginFrom('10.0.0.3', 'ops')->assertOk();
    }

    public function test_operator_cannot_reset_ips(): void
    {
        $ops = $this->makeUser('operator');
        $this->actingAsTenantUser($ops, 'mobile')->deleteJson("/api/v1/company/users/{$ops->id}/login-ips")->assertStatus(403);
    }

    public function test_platform_admin_can_unlock_company_admin(): void
    {
        $admin = $this->makeUser('company_admin', ['username' => 'patron']);
        $this->loginFrom('10.0.0.1', 'patron');
        $this->loginFrom('10.0.0.2', 'patron');
        $token = $this->platformToken();

        $this->withToken($token)->getJson("/api/platform/v1/tenants/{$this->tenant->id}/admins")->assertJsonCount(2, 'data.0.login_ips');
        $this->withToken($token)->deleteJson("/api/platform/v1/tenants/{$this->tenant->id}/users/{$admin->id}/login-ips")->assertOk();
        $this->loginFrom('10.0.0.3', 'patron')->assertOk();
    }
}
