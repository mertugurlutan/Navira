<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * Single source of truth for login names and passwords.
 * Usernames are combined with the firm code as "username@firma", so they must
 * never contain "@", spaces or other characters the login parser would split on.
 */
final class AccountRules
{
    public const USERNAME_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,99}$/';

    public static function normalizeUsername(?string $value): ?string
    {
        return $value === null ? null : mb_strtolower(trim($value));
    }

    /** Lower-case/trim the given input keys before validation so unique checks see the stored form. */
    public static function normalizeRequest(Request $request, string ...$keys): void
    {
        foreach ($keys as $key) {
            if ($request->has($key) && is_string($request->input($key))) {
                $request->merge([$key => self::normalizeUsername($request->input($key))]);
            }
        }
    }

    public static function username(): array
    {
        return ['string', 'max:100', 'regex:'.self::USERNAME_PATTERN];
    }

    public static function password(): Password
    {
        return Password::min(8)->max(200);
    }
}
