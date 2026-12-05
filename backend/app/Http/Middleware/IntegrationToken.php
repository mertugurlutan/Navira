<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntegrationToken
{
    public function handle(Request $request, Closure $next)
    {
        $plain = $request->bearerToken();
        if (!$plain || !str_starts_with($plain, 'ati_')) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Geçerli bir entegrasyon anahtarı gerekli.'], 401);
        }

        $connection = config('tenancy.database.central_connection');
        $record = DB::connection($connection)->table('integration_api_tokens')
            ->where('token_hash', hash('sha256', $plain))
            ->where('is_active', true)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->first();
        if (!$record) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'Entegrasyon anahtarı geçersiz veya iptal edilmiş.'], 401);
        }

        $tenant = Tenant::find($record->tenant_id);
        if (!$tenant || !$tenant->isActive()) {
            return response()->json(['code' => 'tenant_unavailable', 'message' => 'Firma hesabı aktif değil.'], 403);
        }

        tenancy()->initialize($tenant);
        $request->attributes->set('integration_token', $record);
        try {
            DB::connection($connection)->table('integration_api_tokens')->where('id', $record->id)
                ->update(['last_used_at' => now(), 'updated_at' => now()]);
            return $next($request);
        } finally {
            tenancy()->end();
        }
    }
}
