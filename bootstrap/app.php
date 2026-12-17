<?php

use App\Http\Middleware\ApplyInterfaceLocale;
use App\Http\Middleware\RedirectUntilInstalled;
use App\Http\Middleware\SecurityHeaders;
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
        $middleware->append(SecurityHeaders::class);

        // Until the owner account exists, every page leads to the installer (§11). Then the owner's language applies (§12).
        $middleware->web(append: [
            RedirectUntilInstalled::class,
            ApplyInterfaceLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
