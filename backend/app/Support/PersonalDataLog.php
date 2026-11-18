<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Records access to customer personal data that leaves the system (exports, e-mails, imports). */
final class PersonalDataLog
{
    public static function record(Request $request, string $action, int $recordCount, ?string $detail = null): void
    {
        DB::table('personal_data_access_logs')->insert([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'detail' => $detail === null ? null : mb_substr($detail, 0, 500),
            'record_count' => $recordCount,
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
