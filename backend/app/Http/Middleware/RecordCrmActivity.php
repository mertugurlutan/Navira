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
