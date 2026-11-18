<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    private function login(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/platform/v1/auth/login', ['username' => 'root', 'password' => 'platform-pass-123']);
    }

    public function test_new_platform_user_gets_the_single_admin_role(): void
    {
        $user = PlatformUser::create(['username' => 'root', 'name' => 'P', 'password' => 'platform-pass-123']);

        $this->assertSame(PlatformUser::ROLE_ADMIN, $user->fresh()->role);
        $this->login()->assertOk()->assertJsonPath('user.role', 'platform_admin');
    }

    public function test_unknown_role_cannot_log_in_or_use_token(): void
    {
        $user = PlatformUser::create(['username' => 'root', 'name' => 'P', 'password' => 'platform-pass-123']);
        $token = $this->login()->json('token');
        $user->update(['role' => 'viewer']);

        $this->login()->assertStatus(401);
        $this->withToken($token)->getJson('/api/platform/v1/tenants')->assertStatus(401);
    }

    public function test_firm_token_is_not_accepted_on_platform_api(): void
    {
        $this->withToken('akdeniz~1|abc')->getJson('/api/platform/v1/tenants')->assertStatus(401);
    }
}
