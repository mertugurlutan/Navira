<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Apply independent per-IP and per-account limits to both login surfaces.
        // Hash account identifiers so usernames are not stored in cache keys.
        RateLimiter::for('tenant-login', function (Request $request) {
            $account = hash('sha256', mb_strtolower(trim((string) $request->input('username'))));

            return [
                Limit::perMinute(10)->by('tenant-login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('tenant-login-account:'.$account),
            ];
        });

        RateLimiter::for('platform-login', function (Request $request) {
            $account = hash('sha256', mb_strtolower(trim((string) $request->input('username'))));

            return [
                Limit::perMinute(5)->by('platform-login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('platform-login-account:'.$account),
            ];
        });

        // Behind a reverse proxy/load balancer request()->ip() must be the real client (IP rule, throttling).
        if ($proxies = config('app.trusted_proxies')) {
            \Illuminate\Http\Middleware\TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    }
}
