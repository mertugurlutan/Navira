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

        $existing = DB::table('device_tokens')->where('token', $data['token'])->exists();
        $values = [
            'user_id' => $request->user()->id,
            'platform' => $data['platform'],
            'last_used_at' => now(),
            'updated_at' => now(),
        ];
        if (!$existing) $values['created_at'] = now();
        DB::table('device_tokens')->updateOrInsert(['token' => $data['token']], $values);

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
