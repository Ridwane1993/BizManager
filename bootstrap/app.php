<?php

use App\Http\Middleware\EnsureCompanyIsSubscribed;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'subscribed' => EnsureCompanyIsSubscribed::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'paddle/*',
        ]);
        // Les autorisations sont gérées par les policies via le middleware « can ».
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
