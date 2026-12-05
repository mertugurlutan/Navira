<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformUser;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class PlatformAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|max:100',
            'password' => 'required|string|max:200',
            'otp' => 'nullable|digits:6|required_without:recovery_code',
            'recovery_code' => 'nullable|string|min:11|max:20|required_without:otp',
        ]);

        if (!empty($data['otp']) && !empty($data['recovery_code'])) {
            return $this->invalidCredentials();
        }

        $user = PlatformUser::where('username', mb_strtolower(trim($data['username'])))->first();
        if (!$user || !Hash::check($data['password'], $user->password) || !$user->isPlatformAdmin()) {
            return $this->invalidCredentials();
        }

        if (!$user->totp_enabled_at || !$user->totp_secret) {
            return response()->json([
                'code' => 'two_factor_setup_required',
                'message' => 'Platform yöneticisi için iki aşamalı doğrulama etkin değil. Sunucuda php artisan platform:2fa:setup '.$user->username.' komutunu çalıştırın.',
            ], 403);
        }

        $plain = DB::transaction(function () use ($user, $data): ?string {
            $locked = PlatformUser::whereKey($user->id)->lockForUpdate()->first();
            if (!$locked || !$locked->isPlatformAdmin() || !$locked->totp_enabled_at || !$locked->totp_secret || !Hash::check($data['password'], $locked->password)) {
                return null;
            }

            $valid = false;
            if (!empty($data['recovery_code'])) {
                $recoveryCodes = $locked->totp_recovery_codes ?? [];
                $candidate = strtoupper(trim($data['recovery_code']));
                foreach ($recoveryCodes as $index => $hash) {
                    if (Hash::check($candidate, $hash)) {
                        unset($recoveryCodes[$index]);
                        $locked->totp_recovery_codes = array_values($recoveryCodes);
                        $locked->save();
                        $valid = true;
                        break;
                    }
                }
            } else {
                try {
                    $secret = Crypt::decryptString($locked->totp_secret);
                    $step = Totp::verify($secret, (string) $data['otp'], now()->timestamp, $locked->totp_last_used_step);
                } catch (Throwable) {
                    $step = null;
                }

                if ($step !== null) {
                    $locked->totp_last_used_step = $step;
                    $locked->save();
                    $valid = true;
                }
            }

            if (!$valid) {
                return null;
            }

            $token = Str::random(64);
            DB::table('platform_access_tokens')->insert([
                'platform_user_id' => $locked->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(12),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $token;
        });

        if (!$plain) {
            return $this->invalidCredentials();
        }

        return response()->json(['token' => $plain, 'user' => $user->only(['id', 'username', 'name', 'role'])]);
    }

    private function invalidCredentials()
    {
        return response()->json(['code' => 'invalid_credentials', 'message' => 'Kullanıcı adı, şifre veya doğrulama kodu hatalı.'], 401);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $request->attributes->get('platform_user')->only(['id', 'username', 'name'])]);
    }

    public function logout(Request $request)
    {
        $bearer = $request->bearerToken();
        DB::table('platform_access_tokens')->where('token_hash', hash('sha256', $bearer))->delete();
        return response()->json(['ok' => true]);
    }
}
