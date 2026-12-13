<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\VerifyFirebaseToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'firebase.auth' => VerifyFirebaseToken::class,
            'user.active' => EnsureUserIsActive::class,
        ]);

        app()->booted(static function () use ($middleware): void {
            $trustedProxies = config('app.trusted_proxies');

            if (is_string($trustedProxies)) {
                $trustedProxies = trim($trustedProxies);
            }

            if (filled($trustedProxies)) {
                $middleware->trustProxies(at: $trustedProxies);
            }
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
