<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccountRules;
use App\Support\LoginIpGuard;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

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
            'otp' => 'nullable|digits:6',
            'recovery_code' => 'nullable|string|min:11|max:20',
            'device.platform' => 'nullable|in:ios,android',
            'device.token' => 'nullable|string|max:500',
        ]);

        // "emre@akdeniz" -> kullanıcı: emre, firma: akdeniz
        [$username, $code] = array_pad(explode('@', strtolower(trim($d['username'])), 2), 2, null);
        $tenant = $code ? Tenant::find($code) : null;
        if (!$tenant) {
            return $this->fail('invalid_credentials', 'Kullanıcı adı veya şifre hatalı.');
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

            // Firma yöneticileri ve operatörler için ikinci faktör zorunludur.
            // Şoför ve karşılamacı hesaplarının mevcut mobil/web akışı değişmez.
            if ($user->isStaff()) {
                if (!$user->totp_enabled_at || !$user->totp_secret) {
                    return response()->json([
                        'code' => 'two_factor_setup_required',
                        'message' => 'Bu hesap için iki aşamalı doğrulama zorunludur. Firma kodu ve kullanıcı adıyla sunucuda php artisan tenant:2fa:setup '.$tenant->id.' '.$user->username.' komutunu çalıştırın.',
                    ], 403);
                }

                $hasOtp = !empty($d['otp']);
                $hasRecoveryCode = !empty($d['recovery_code']);
                if ($hasOtp === $hasRecoveryCode) {
                    return response()->json([
                        'code' => 'two_factor_required',
                        'message' => 'Authenticator uygulamanızdaki 6 haneli kodu veya tek kullanımlık kurtarma kodunu girin.',
                    ], 422);
                }

                $verified = DB::transaction(function () use ($user, $d, $hasOtp): bool {
                    $locked = User::whereKey($user->id)->lockForUpdate()->first();
                    if (!$locked || !$locked->is_active || !$locked->isStaff() || !$locked->canUseClient($d['client']) || !Hash::check($d['password'], $locked->password) || !$locked->totp_enabled_at || !$locked->totp_secret) {
                        return false;
                    }

                    if ($hasOtp) {
                        try {
                            $secret = Crypt::decryptString($locked->totp_secret);
                            $step = Totp::verify($secret, (string) $d['otp'], now()->timestamp, $locked->totp_last_used_step);
                        } catch (Throwable) {
                            $step = null;
                        }

                        if ($step === null) {
                            return false;
                        }

                        $locked->totp_last_used_step = $step;
                        $locked->save();
                        return true;
                    }

                    $candidate = strtoupper(trim((string) $d['recovery_code']));
                    $codes = $locked->totp_recovery_codes ?? [];
                    foreach ($codes as $index => $hash) {
                        if (Hash::check($candidate, $hash)) {
                            unset($codes[$index]);
                            $locked->totp_recovery_codes = array_values($codes);
                            $locked->save();
                            return true;
                        }
                    }

                    return false;
                });

                if (!$verified) {
                    return $this->fail('invalid_two_factor', 'Doğrulama kodu geçersiz veya daha önce kullanılmış.');
                }
            }

            // Legacy two-IP binding remains until the TOTP rollout is complete.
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
                'token' => $tenant->id.'~'.$user->createToken($d['client'])->plainTextToken,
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
