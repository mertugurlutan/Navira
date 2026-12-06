<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^(Expo|Exponent)PushToken\[[A-Za-z0-9_-]+\]$/'],
            'platform' => 'required|in:ios,android',
        ]);

        $userId = (int) $request->user()->id;
        $now = now();

        // Insert only if the token is not registered yet. A unique-token conflict
        // must never transfer ownership from another account.
        $owned = DB::transaction(function () use ($data, $userId, $now): bool {
            DB::table('device_tokens')->insertOrIgnore([
                'user_id' => $userId,
                'platform' => $data['platform'],
                'token' => $data['token'],
                'last_used_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $record = DB::table('device_tokens')
                ->where('token', $data['token'])
                ->lockForUpdate()
                ->first();

            if (!$record || (int) $record->user_id !== $userId) {
                return false;
            }

            DB::table('device_tokens')
                ->where('token', $data['token'])
                ->where('user_id', $userId)
                ->update([
                    'platform' => $data['platform'],
                    'last_used_at' => $now,
                    'updated_at' => $now,
                ]);

            return true;
        });

        if (!$owned) {
            return response()->json([
                'code' => 'device_token_in_use',
                'message' => 'Bu bildirim anahtarı başka bir kullanıcıya kayıtlı.',
            ], 409);
        }

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^(Expo|Exponent)PushToken\[[A-Za-z0-9_-]+\]$/'],
        ]);

        DB::table('device_tokens')->where('user_id', $request->user()->id)->where('token', $data['token'])->delete();
        return response()->json(['ok' => true]);
    }
}
