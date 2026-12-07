<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Tests\TenantTestCase;

class PasswordAndUsernameTest extends TenantTestCase
{
    private function tokenCount(User $user): int
    {
        return $this->inTenant(fn () => $user->tokens()->count());
    }

    public function test_user_changes_own_password_and_other_sessions_close(): void
    {
        $user = $this->makeUser('operator', ['username' => 'ayse']);
        $other = $this->tokenFor($user, 'mobile');
        $current = $this->tokenFor($user, 'web');

        $this->withToken($current)->putJson('/api/v1/me/password', [
            'current_password' => 'secret-pass-1', 'password' => 'yeni-sifre-22', 'password_confirmation' => 'yeni-sifre-22',
        ])->assertOk();

        $this->assertSame(1, $this->tokenCount($user));
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/v1/me')->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/v1/me')->assertOk();
        $this->postJson('/api/v1/auth/login', ['username' => 'ayse@'.$this->tenant->id, 'password' => 'yeni-sifre-22', 'client' => 'web', 'otp' => Totp::codeAt($this->staffTotpSecret, now()->timestamp)])->assertOk();
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = $this->makeUser('driver');

        $this->actingAsTenantUser($user)->putJson('/api/v1/me/password', [
            'current_password' => 'yanlis', 'password' => 'yeni-sifre-22', 'password_confirmation' => 'yeni-sifre-22',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');
    }

    public function test_admin_password_reset_closes_all_sessions_of_target(): void
    {
        $admin = $this->makeUser('company_admin');
        $operator = $this->makeUser('operator');
        $this->tokenFor($operator, 'web');
        $this->tokenFor($operator, 'mobile');

        $this->actingAsTenantUser($admin)->putJson("/api/v1/company/users/{$operator->id}", ['password' => 'baska-sifre-33'])->assertOk();

        $this->assertSame(0, $this->tokenCount($operator));
    }

    public function test_staff_driver_password_reset_closes_driver_sessions(): void
    {
        $operator = $this->makeUser('operator');
        [$driverUser, $driver] = $this->makeReadyDriver();
        $this->tokenFor($driverUser, 'mobile');

        $this->actingAsTenantUser($operator)->putJson("/api/v1/drivers/{$driver->id}", ['password' => 'baska-sifre-33'])->assertOk();

        $this->assertSame(0, $this->tokenCount($driverUser));
    }

    public function test_driver_username_cannot_contain_at_sign_or_spaces(): void
    {
        $operator = $this->makeUser('operator');
        $this->actingAsTenantUser($operator);

        foreach (['ali@veli', 'ali veli', '.ali'] as $bad) {
            $this->postJson('/api/v1/drivers', ['username' => $bad, 'name' => 'Ali', 'password' => 'secret-pass-1'])
                ->assertStatus(422)->assertJsonValidationErrors('username');
        }
    }

    public function test_username_is_normalized_before_uniqueness_check(): void
    {
        $operator = $this->makeUser('operator');
        $this->makeUser('driver', ['username' => 'emre']);

        $this->actingAsTenantUser($operator)
            ->postJson('/api/v1/drivers', ['username' => ' EMRE ', 'name' => 'Emre 2', 'password' => 'secret-pass-1'])
            ->assertStatus(422)->assertJsonValidationErrors('username');
    }
}
