<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

    public function test_platform_password_reset_revokes_old_sessions(): void
    {
        PlatformUser::create(['username' => 'root', 'name' => 'Platform Admin', 'password' => 'platform-pass-123']);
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
        PlatformUser::create(['username' => 'root', 'name' => 'Platform Admin', 'password' => 'platform-pass-123']);
        $token = $this->login()->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/platform/v1/greeter/jobs')->assertNotFound();
        $this->withToken($token)->postJson('/api/platform/v1/greeter/jobs/1/greet')->assertNotFound();
        $this->withToken($token)->getJson('/api/platform/v1/workspace/greeters')->assertNotFound();
        $this->withToken($token)->getJson('/api/platform/v1/workspace/jobs/1/greeter')->assertNotFound();
        $this->withToken($token)->putJson('/api/platform/v1/workspace/jobs/1/greeter', ['greeter_user_id' => 1])->assertNotFound();

        // Central platform authentication remains available for its intended API.
        $this->withToken($token)->getJson('/api/platform/v1/tenants')->assertOk();
    }

    public function test_platform_token_is_not_accepted_by_tenant_api(): void
    {
        PlatformUser::create(['username' => 'root', 'name' => 'Platform Admin', 'password' => 'platform-pass-123']);
        $token = $this->login()->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/greeter/jobs')->assertUnauthorized();
    }
}
