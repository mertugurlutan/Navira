<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PlatformAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['username' => 'required|string|max:100', 'password' => 'required|string|max:200']);
        $user = PlatformUser::where('username', mb_strtolower(trim($data['username'])))->where('is_active', true)->first();
        if (!$user || !Hash::check($data['password'], $user->password) || !$user->isPlatformAdmin()) {
            return response()->json(['code' => 'invalid_credentials', 'message' => 'Kullanıcı adı veya şifre hatalı.'], 401);
        }

        $plain = Str::random(64);
        DB::table('platform_access_tokens')->insert([
            'platform_user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addHours(12),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return response()->json(['token' => $plain, 'user' => $user->only(['id', 'username', 'name', 'role'])]);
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
