<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The payment provider posts here from its own pages and servers (Faz 3).
        $middleware->validateCsrfTokens(except: ['odeme/donus', 'abonelik/donus', 'webhooks/iyzico', 'webhooks/paytr', 'webhooks/whatsapp']);
        // Coolify's proxy reaches the app from the Docker network: trust forwarded IP/https only from private addresses,
        // so a public client cannot fake its IP to dodge the per-IP limits.
        $middleware->trustProxies(at: ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Error tracking (Faz 9): sends nothing while SENTRY_LARAVEL_DSN is empty.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
