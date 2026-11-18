<?php

namespace App\Http\Middleware;

use App\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class PlatformAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        if (!$bearer) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Platform yöneticisi girişi gerekli.'], 401);
        }

        $token = DB::table('platform_access_tokens')
            ->where('token_hash', hash('sha256', $bearer))
            ->where('expires_at', '>', now())
            ->first();
        $user = $token ? PlatformUser::whereKey($token->platform_user_id)->where('is_active', true)->first() : null;
        if (!$user) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Platform oturumu geçersiz veya süresi dolmuş.'], 401);
        }

        $request->attributes->set('platform_user', $user);
        return $next($request);
    }
}
