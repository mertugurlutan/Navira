<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant.token' => \App\Http\Middleware\TenantFromToken::class,
            'integration.token' => \App\Http\Middleware\IntegrationToken::class,
            'integration.signature' => \App\Http\Middleware\VerifyIntegrationSignature::class,
        ]);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\TenantFromToken::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
