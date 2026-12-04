<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Web staff (operator, company_admin) may use at most MAX_IPS distinct addresses.
 * The first addresses seen are bound automatically; a company admin (or the
 * platform admin) clears them. Mobile clients and drivers are exempt.
 */
final class LoginIpGuard
{
    public const MAX_IPS = 2;

    public static function applies(User $user, string $client): bool
    {
        return $client === 'web' && $user->isStaff();
    }

    /** Bind the IP if there is room; false when the user already has MAX_IPS other addresses. */
    public static function allowAndRecord(User $user, string $ip): bool
    {
        return DB::transaction(function () use ($user, $ip) {
            // Serialize concurrent logins of the same user so two new IPs can't both slip in.
            User::whereKey($user->id)->lockForUpdate()->first();
            $now = now();
            $ipQuery = DB::table('user_login_ips')->where('user_id', $user->id)->where('ip', $ip);
            if ($ipQuery->exists()) {
                $ipQuery->update(['last_seen_at' => $now]);
                return true;
            }
            if (DB::table('user_login_ips')->where('user_id', $user->id)->count() >= self::MAX_IPS) {
                return false;
            }
            DB::table('user_login_ips')->insert(['user_id' => $user->id, 'ip' => $ip, 'first_seen_at' => $now, 'last_seen_at' => $now]);
            return true;
        });
    }

    public static function isKnown(User $user, string $ip): bool
    {
        return DB::table('user_login_ips')->where('user_id', $user->id)->where('ip', $ip)->exists();
    }

    public static function list(User $user): array
    {
        return DB::table('user_login_ips')->where('user_id', $user->id)->orderBy('first_seen_at')
            ->get(['ip', 'first_seen_at', 'last_seen_at'])->all();
    }

    /** Remove bound IPs and end web sessions so the user signs in again from the new address. */
    public static function reset(User $user): void
    {
        DB::transaction(function () use ($user) {
            DB::table('user_login_ips')->where('user_id', $user->id)->delete();
            $user->tokens()->where('name', 'web')->delete();
        });
    }

    public static function deniedResponse()
    {
        return response()->json([
            'code' => 'ip_not_allowed',
            'message' => 'Bu hesap en fazla '.self::MAX_IPS.' farklı IP adresinden kullanılabilir. Firma yöneticinizden IP kaydını sıfırlamasını isteyin.',
        ], 403);
    }
}
