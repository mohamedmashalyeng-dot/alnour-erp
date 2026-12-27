<?php

use App\Http\Middleware\DefendAgainstBots;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PseudoCron;
use App\Http\Middleware\RequireTwoFactorForAdmins;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hostile/useless requests are refused before the session starts (no session row, no database work).
        $middleware->prepend(DefendAgainstBots::class);
        $middleware->web(append: [
            SetLocale::class,
            EnsureUserIsActive::class,
            SecurityHeaders::class,
            EnsureFeatureEnabled::class,
            // Per-IP / per-user ceiling for every web request (Livewire calls included); see AppServiceProvider.
            ThrottleRequests::class.':web',
            RequireTwoFactorForAdmins::class,
            PseudoCron::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        // Only trust X-Forwarded-* from explicitly configured proxies (config erp.trusted_proxies).
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
