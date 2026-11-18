<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;

/**
 * Oturum anahtarı "firmakodu~anahtar" biçimindedir (örn. akdeniz~12|abc...).
 * Firma kodundan firma veritabanına geçilir, Sanctum'a sadece anahtar kısmı verilir.
 * auth:sanctum'dan ÖNCE çalışmalıdır.
 */
class TenantFromToken
{
    public function handle(Request $request, Closure $next)
    {
        $bearer = $request->bearerToken();
        if (!$bearer || !str_contains($bearer, '~')) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Oturum gerekli.'], 401);
        }

        [$code, $token] = explode('~', $bearer, 2);
        $tenant = Tenant::find($code);
        if (!$tenant) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Oturum geçersiz.'], 401);
        }
        if (!$tenant->isActive()) {
            return response()->json(['code' => 'tenant_suspended', 'message' => 'Firma hesabı aktif değil.'], 403);
        }

        tenancy()->initialize($tenant);
        $request->headers->set('Authorization', 'Bearer ' . $token);

        try {
            return $next($request);
        } finally {
            tenancy()->end();
        }
    }
}
