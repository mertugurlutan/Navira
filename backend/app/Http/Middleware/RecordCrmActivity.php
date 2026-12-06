<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RecordCrmActivity
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        $response = $next($request);

        // Record successful reads of CRM resources containing personal or financial data.
        // Logs contain only the scope, record count and actor metadata, never field values.
        $access = null;
        if ($actor?->isStaff() && $request->isMethod('GET') && $response->isSuccessful()) {
            if (preg_match('#^api/v1/crm/profiles/drivers/(\\d+)$#', $request->path(), $matches)) {
                $access = ['crm_driver_profile_view', 'driver_id:'.$matches[1], 1];
            } elseif (preg_match('#^api/v1/crm/profiles/vehicles/(\\d+)$#', $request->path(), $matches)) {
                $access = ['crm_vehicle_profile_view', 'vehicle_id:'.$matches[1], 1];
            } elseif ($request->path() === 'api/v1/crm/records/accounts') {
                $payload = json_decode($response->getContent(), true);
                $count = is_array($payload['data'] ?? null) ? count($payload['data']) : 0;
                $access = ['crm_account_list', 'scope:accounts', $count];
            }
        }
        if ($access && Schema::hasTable('personal_data_access_logs')) {
            DB::table('personal_data_access_logs')->insert([
                'user_id' => $actor->id,
                'action' => $access[0],
                'detail' => $access[1],
                'record_count' => $access[2],
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        }

        // Never persist request bodies: they may contain passwords, tokens or personal details.
        if ($actor?->isStaff() && !$request->isMethodSafe() && $response->isSuccessful()
            && Schema::hasTable('crm_activity')) {
            DB::table('crm_activity')->insert([
                'actor_id' => $actor->id, 'actor_name' => mb_substr($actor->name, 0, 160),
                'method' => $request->method(), 'resource' => mb_substr($request->path(), 0, 255),
                'status' => $response->getStatusCode(), 'created_at' => now(),
            ]);
        }
        return $response;
    }
}
