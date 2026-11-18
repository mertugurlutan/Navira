<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\AccountRules;
use App\Support\LoginIpGuard;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private function fail(string $code, string $message, int $status = 401)
    {
        return response()->json(['code' => $code, 'message' => $message], $status);
    }

    public function login(Request $r)
    {
        $d = $r->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
            'client' => 'required|in:mobile,web',
            'device.platform' => 'nullable|in:ios,android',
            'device.token' => 'nullable|string|max:500',
        ]);

        // "emre@akdeniz" -> kullanıcı: emre, firma: akdeniz
        [$username, $code] = array_pad(explode('@', strtolower(trim($d['username'])), 2), 2, null);
        $tenant = $code ? Tenant::find($code) : null;
        if (!$tenant) {
            return $this->fail('invalid_credentials', 'Kullanıcı adı veya şifre hatalı.'); // firma var mı yok mu belli edilmez
        }
        if (!$tenant->isActive()) {
            return $this->fail('tenant_suspended', 'Firma hesabı aktif değil.', 403);
        }

        tenancy()->initialize($tenant);

        try {
            $user = User::where('username', $username)->where('is_active', true)->first();
            if (!$user || !Hash::check($d['password'], $user->password)) {
                return $this->fail('invalid_credentials', 'Kullanıcı adı veya şifre hatalı.');
            }
            if (!$user->canUseClient($d['client'])) {
                return $this->fail('client_not_allowed', 'Bu kullanıcı bu istemciden giriş yapamaz.', 403);
            }
            if (LoginIpGuard::applies($user, $d['client']) && !LoginIpGuard::allowAndRecord($user, (string) $r->ip())) {
                return LoginIpGuard::deniedResponse();
            }

            if (!empty($d['device']['token'])) {
                DB::table('device_tokens')->updateOrInsert(
                    ['token' => $d['device']['token']],
                    [
                        'user_id' => $user->id,
                        'platform' => $d['device']['platform'] ?? 'android',
                        'last_used_at' => now(),
                        'updated_at' => now(),
                    ] + (DB::table('device_tokens')->where('token', $d['device']['token'])->exists() ? [] : ['created_at' => now()])
                );
            }

            return response()->json([
                'token' => $tenant->id . '~' . $user->createToken($d['client'])->plainTextToken,
                'user' => $user->only(['id', 'name', 'username', 'role']) + ['driver_id' => $user->driver?->id],
                'tenant' => ['code' => $tenant->id, 'name' => $tenant->name, 'timezone' => $tenant->timezone],
            ]);
        } finally {
            tenancy()->end();
        }
    }

    public function me(Request $r)
    {
        $tenant = tenant();
        return response()->json([
            'user' => $r->user()->only(['id', 'name', 'username', 'role']) + ['driver_id' => $r->user()->driver?->id],
            'tenant' => ['code' => $tenant->id, 'name' => $tenant->name, 'timezone' => $tenant->timezone],
        ]);
    }

    // PUT /me/password: own password; every other session of this user is closed.
    public function changePassword(Request $r)
    {
        $d = $r->validate([
            'current_password' => 'required|string|max:200',
            'password' => ['required', 'string', 'confirmed', 'different:current_password', AccountRules::password()],
        ]);
        $user = $r->user();
        if (!Hash::check($d['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mevcut şifre hatalı.']);
        }

        DB::transaction(function () use ($user, $d) {
            $user->update(['password' => $d['password']]);
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        });

        return response()->json(['ok' => true, 'message' => 'Şifreniz değiştirildi; diğer cihazlardaki oturumlar kapatıldı.']);
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()->delete();
        return response()->json(['ok' => true]);
    }
}
