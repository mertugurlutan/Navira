<?php

namespace App\Http\Middleware;

use App\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class PlatformAuthenticate
{
    private function responseCount(Response $response): int
    {
        if (!method_exists($response, 'getData')) return 0;
        $payload = $response->getData(true);
        $data = is_array($payload) ? ($payload['data'] ?? null) : null;
        return is_array($data) ? count($data) : 0;
    }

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
        $user = $token ? PlatformUser::whereKey($token->platform_user_id)->first() : null;
        if (!$user?->isPlatformAdmin()) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Platform oturumu geçersiz veya süresi dolmuş.'], 401);
        }

        $request->attributes->set('platform_user', $user);
        $response = $next($request);

        if ($request->isMethod('GET') && $response->isSuccessful()) {
            $path = $request->path();
            $access = match (true) {
                $path === 'api/platform/v1/me' => ['platform_own_profile_view', 'scope:platform_me', 1],
                $path === 'api/platform/v1/tenants' => ['platform_tenant_list', 'scope:tenants', $this->responseCount($response)],
                preg_match('#^api/platform/v1/tenants/([^/]+)/admins$#', $path, $matches) === 1
                    => ['platform_tenant_admin_list', 'tenant_id:'.$matches[1], $this->responseCount($response)],
                default => null,
            };

            if ($access && Schema::hasTable('platform_data_access_logs')) {
                DB::table('platform_data_access_logs')->insert([
                    'platform_user_id' => $user->id,
                    'action' => $access[0],
                    'detail' => $access[1],
                    'record_count' => $access[2],
                    'ip' => $request->ip(),
                    'created_at' => now(),
                ]);
            }
        }

        return $response;
    }
}
