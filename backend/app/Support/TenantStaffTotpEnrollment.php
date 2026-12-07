<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class TenantStaffTotpEnrollment
{
    /**
     * Confirm a newly generated authenticator code, replace the user's factor,
     * store recovery-code hashes, and revoke every existing session atomically.
     */
    public function enroll(User $user, string $secret, string $code, array $recoveryCodes): bool
    {
        $step = Totp::verify($secret, $code, now()->timestamp);
        if ($step === null || $recoveryCodes === []) {
            return false;
        }

        return DB::transaction(function () use ($user, $secret, $step, $recoveryCodes): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$locked || !$locked->is_active || !$locked->isStaff()) {
                return false;
            }

            $locked->forceFill([
                'totp_secret' => Crypt::encryptString($secret),
                'totp_enabled_at' => now(),
                'totp_last_used_step' => $step,
                'totp_recovery_codes' => array_map(
                    static fn (string $recoveryCode): string => Hash::make($recoveryCode),
                    $recoveryCodes
                ),
            ])->save();

            $locked->tokens()->delete();
            return true;
        });
    }
}
