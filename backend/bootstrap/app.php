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
        // behind Railway's (or any host's) HTTPS proxy: trust it, so links come out as https
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [\App\Http\Middleware\SetLocale::class]);
        $middleware->alias([
            'owner' => \App\Http\Middleware\EnsureOwner::class,
            'player' => \App\Http\Middleware\EnsureCanPlay::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
