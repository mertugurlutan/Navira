<?php

namespace App\Http\Middleware;

use App\Support\LoginIpGuard;
use Closure;
use Illuminate\Http\Request;

/** Rejects a web staff token used from an address that was not bound at sign-in. */
class EnforceLoginIp
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $client = (string) $user?->currentAccessToken()?->name;
        if ($user && LoginIpGuard::applies($user, $client) && !LoginIpGuard::isKnown($user, (string) $request->ip())) {
            return LoginIpGuard::deniedResponse();
        }

        return $next($request);
    }
}
