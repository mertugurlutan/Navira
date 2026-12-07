<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Support\Totp;
use App\Support\TenantStaffTotpEnrollment;
use Illuminate\Support\Facades\Crypt;
use Tests\TenantTestCase;

class AuthTest extends TenantTestCase
{
    public function test_user_can_log_in_with_username_at_tenant(): void
    {
        $user = $this->makeUser('operator', ['username' => 'ayse']);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'Ayse@'.strtoupper($this->tenant->id), 'password' => 'secret-pass-1', 'client' => 'web',
            'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp),
        ]);

        $response->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonPath('tenant.code', $this->tenant->id);
        $this->assertStringStartsWith($this->tenant->id.'~', $response->json('token'));
    }

    public function test_wrong_password_and_unknown_tenant_look_the_same(): void
    {
        $this->makeUser('operator', ['username' => 'ayse']);

        $wrong = $this->postJson('/api/v1/auth/login', ['username' => 'ayse@'.$this->tenant->id, 'password' => 'nope', 'client' => 'web']);
        $unknown = $this->postJson('/api/v1/auth/login', ['username' => 'ayse@yokboylefirma', 'password' => 'nope', 'client' => 'web']);

        $wrong->assertStatus(401)->assertJsonPath('code', 'invalid_credentials');
        $unknown->assertStatus(401)->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->makeUser('operator', ['username' => 'pasif', 'is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['username' => 'pasif@'.$this->tenant->id, 'password' => 'secret-pass-1', 'client' => 'web'])
            ->assertStatus(401);
    }

    public function test_suspended_tenant_blocks_existing_tokens(): void
    {
        $user = $this->makeUser('operator');
        $this->actingAsTenantUser($user);
        $this->tenant->update(['status' => 'suspended']);

        $this->getJson('/api/v1/me')->assertStatus(403)->assertJsonPath('code', 'tenant_suspended');
    }

    public function test_token_from_one_tenant_does_not_work_in_another(): void
    {
        $other = $this->createTenant();
        $user = $this->makeUser('operator');
        [, $plain] = explode('~', $this->tokenFor($user), 2);

        $this->withToken($other->id.'~'.$plain)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = $this->makeUser('operator');
        $token = $this->tokenFor($user);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_tenant_context_is_switched_per_request_and_always_closed(): void
    {
        $firstUser = $this->makeUser('operator', ['username' => 'first-firm']);
        $secondTenant = $this->createTenant(['name' => 'İkinci Firma']);
        $secondUser = $this->makeUser('operator', ['username' => 'second-firm'], $secondTenant);

        $firstToken = $this->tokenFor($firstUser, 'web', $this->tenant);
        $secondToken = $this->tokenFor($secondUser, 'web', $secondTenant);

        $this->withToken($firstToken)->getJson('/api/v1/me')
            ->assertOk()->assertJsonPath('user.id', $firstUser->id)
            ->assertJsonPath('tenant.code', $this->tenant->id);
        $this->assertFalse(tenancy()->initialized, 'Tenant context must be closed after the request.');

        $this->app['auth']->forgetGuards();
        $this->withToken($secondToken)->getJson('/api/v1/me')
            ->assertOk()->assertJsonPath('user.id', $secondUser->id)
            ->assertJsonPath('tenant.code', $secondTenant->id);
        $this->assertFalse(tenancy()->initialized, 'Tenant context must be closed after every request.');
    }
    public function test_device_token_cannot_be_reassigned_to_another_user(): void
    {
        $owner = $this->makeUser('operator');
        $attacker = $this->makeUser('operator');
        $deviceToken = 'ExpoPushToken[shared-device-token-123]';

        $this->actingAsTenantUser($owner)
            ->postJson('/api/v1/device-tokens', ['token' => $deviceToken, 'platform' => 'ios'])
            ->assertOk();

        $this->actingAsTenantUser($attacker)
            ->postJson('/api/v1/device-tokens', ['token' => $deviceToken, 'platform' => 'android'])
            ->assertConflict()
            ->assertJsonPath('code', 'device_token_in_use');

        $stored = $this->inTenant(fn () => DB::table('device_tokens')->where('token', $deviceToken)->first());
        $this->assertSame($owner->id, (int) $stored->user_id);
        $this->assertSame('ios', $stored->platform);
    }

    public function test_tenant_login_is_limited_per_account_across_different_ips(): void
    {
        $this->makeUser('operator', ['username' => 'rate-limited']);

        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])
                ->postJson('/api/v1/auth/login', [
                    'username' => 'rate-limited@'.$this->tenant->id,
                    'password' => 'wrong-password',
                    'client' => 'web',
                ])->assertUnauthorized();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->postJson('/api/v1/auth/login', [
                'username' => 'RATE-LIMITED@'.strtoupper($this->tenant->id),
                'password' => 'wrong-password',
                'client' => 'web',
            ])->assertTooManyRequests();
    }


    public function test_staff_login_requires_a_valid_totp_code(): void
    {
        $this->makeUser('operator', ['username' => 'ayse']);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'ayse@'.$this->tenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
        ])->assertStatus(422)->assertJsonPath('code', 'two_factor_required');

        $this->postJson('/api/v1/auth/login', [
            'username' => 'ayse@'.$this->tenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
            'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp),
        ])->assertOk();
    }

    public function test_staff_totp_code_cannot_be_replayed(): void
    {
        $this->makeUser('operator', ['username' => 'ayse']);
        $payload = [
            'username' => 'ayse@'.$this->tenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
            'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp),
        ];

        $this->postJson('/api/v1/auth/login', $payload)->assertOk();
        $this->postJson('/api/v1/auth/login', $payload)->assertUnauthorized();
        $this->assertSame(1, $this->inTenant(fn () => DB::table('personal_access_tokens')->count()));
    }

    public function test_staff_recovery_code_is_consumed_once(): void
    {
        $user = $this->makeUser('operator', ['username' => 'ayse']);
        $this->inTenant(function () use ($user): void {
            $user->forceFill(['totp_recovery_codes' => [Hash::make('ABCDE-12345')]])->save();
        });

        $payload = [
            'username' => 'ayse@'.$this->tenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
            'recovery_code' => 'abcde-12345',
        ];
        $this->postJson('/api/v1/auth/login', $payload)->assertOk();
        $this->postJson('/api/v1/auth/login', $payload)->assertUnauthorized();
    }


    public function test_staff_without_enrollment_is_required_to_set_up_totp(): void
    {
        $user = $this->makeUser('company_admin', ['username' => 'patron']);
        $this->inTenant(function () use ($user): void {
            $user->forceFill(['totp_secret' => null, 'totp_enabled_at' => null])->save();
        });

        $this->postJson('/api/v1/auth/login', [
            'username' => 'patron@'.$this->tenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
            'otp' => '123456',
        ])->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
    }

    public function test_driver_login_does_not_require_totp(): void
    {
        $this->makeUser('driver', ['username' => 'sofor']);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'sofor@'.$this->tenant->id,
            'password' => 'secret-pass-1',
            'client' => 'mobile',
        ])->assertOk();
    }


    public function test_totp_secret_and_code_are_isolated_between_tenants(): void
    {
        $this->makeUser('operator', ['username' => 'shared']);
        $otherTenant = $this->createTenant(['name' => 'Other Firm']);
        $otherUser = $this->makeUser('operator', ['username' => 'shared'], $otherTenant);
        $otherSecret = Totp::generateSecret();

        $otherTenant->run(function () use ($otherUser, $otherSecret): void {
            $otherUser->forceFill([
                'totp_secret' => \Illuminate\Support\Facades\Crypt::encryptString($otherSecret),
                'totp_enabled_at' => now(),
                'totp_last_used_step' => null,
                'totp_recovery_codes' => [],
            ])->save();
        });

        $this->postJson('/api/v1/auth/login', [
            'username' => 'shared@'.$otherTenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
            'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp),
        ])->assertUnauthorized()->assertJsonPath('code', 'invalid_two_factor');

        $this->postJson('/api/v1/auth/login', [
            'username' => 'shared@'.$otherTenant->id,
            'password' => 'secret-pass-1',
            'client' => 'web',
            'otp' => Totp::codeAt($otherSecret, now()->timestamp),
        ])->assertOk();
    }


    public function test_staff_totp_reset_rotates_secret_and_revokes_existing_sessions(): void
    {
        $user = $this->makeUser('operator', ['username' => 'ayse']);
        $token = $this->tokenFor($user, 'web');
        $newSecret = Totp::generateSecret();
        $recoveryCodes = Totp::generateRecoveryCodes();

        $enrolled = $this->inTenant(fn () => app(TenantStaffTotpEnrollment::class)->enroll(
            $user,
            $newSecret,
            Totp::codeAt($newSecret, now()->timestamp),
            $recoveryCodes
        ));

        $this->assertTrue($enrolled);
        $storedSecret = $this->inTenant(fn () => $user->fresh()->totp_secret);
        $storedCodes = $this->inTenant(fn () => $user->fresh()->totp_recovery_codes);
        $this->assertSame($newSecret, Crypt::decryptString($storedSecret));
        $this->assertCount(10, $storedCodes);
        $this->assertNotSame($recoveryCodes[0], $storedCodes[0]);
        $this->assertSame(0, $this->inTenant(fn () => $user->tokens()->count()));

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_invalid_totp_reset_does_not_change_the_existing_factor(): void
    {
        $user = $this->makeUser('operator', ['username' => 'ayse']);
        $before = $this->inTenant(fn () => $user->fresh()->totp_secret);
        $token = $this->tokenFor($user, 'web');
        $newSecret = Totp::generateSecret();

        $enrolled = $this->inTenant(fn () => app(TenantStaffTotpEnrollment::class)->enroll(
            $user,
            $newSecret,
            'not-a-code',
            Totp::generateRecoveryCodes()
        ));

        $this->assertFalse($enrolled);
        $this->assertSame($before, $this->inTenant(fn () => $user->fresh()->totp_secret));
        $this->assertSame(1, $this->inTenant(fn () => $user->tokens()->count()));
    }

}
