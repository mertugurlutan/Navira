<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class PruneTokensTest extends TenantTestCase
{
    public function test_expired_tenant_and_platform_tokens_are_deleted(): void
    {
        $user = $this->makeUser('driver');
        $this->tokenFor($user, 'mobile');
        $this->tokenFor($user, 'mobile');
        $this->inTenant(fn () => DB::table('personal_access_tokens')->orderBy('id')->limit(1)
            ->update(['created_at' => now()->subMinutes((int) config('sanctum.expiration') + 5)]));
        $admin = PlatformUser::create(['username' => 'root', 'name' => 'P', 'password' => 'platform-pass-123']);
        DB::table('platform_access_tokens')->insert([
            ['platform_user_id' => $admin->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()],
            ['platform_user_id' => $admin->id, 'token_hash' => str_repeat('b', 64), 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('tokens:prune-expired')->assertSuccessful();

        $this->assertSame(1, $this->inTenant(fn () => DB::table('personal_access_tokens')->count()));
        $this->assertSame(1, DB::table('platform_access_tokens')->count());
    }
}
