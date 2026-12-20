<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind Render's HTTPS proxy: trust it so URLs/cookies use https
        $middleware->trustProxies(at: '*');
        $middleware->prepend(HandleCors::class);
        $middleware->validateCsrfTokens(except: [
            'api/webhooks/paga/persistent-account',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
