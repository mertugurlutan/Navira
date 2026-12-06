<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

class RecordCrmActivity
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        $response = $next($request);

        // Driver CRM profiles contain identity, licence and banking details.
        // Record successful reads without copying any personal values.
        if ($actor?->isStaff() && $request->isMethod('GET') && $response->isSuccessful()
            && preg_match('#^api/v1/crm/profiles/drivers/(\\d+)$#', $request->path(), $matches)
            && Schema::hasTable('personal_data_access_logs')) {
            DB::table('personal_data_access_logs')->insert([
                'user_id' => $actor->id,
                'action' => 'crm_driver_profile_view',
                'detail' => 'driver_id:'.$matches[1],
                'record_count' => 1,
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
