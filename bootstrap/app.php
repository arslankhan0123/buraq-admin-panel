<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureMasterAdmin;
use App\Http\Middleware\InitializeTenancy;
use App\Http\Middleware\RedirectIfSignedIn;
use App\Http\Middleware\TenantCan;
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
            'master' => EnsureMasterAdmin::class,
            'tenancy' => InitializeTenancy::class,
            'tenant.can' => TenantCan::class,
            'signed.out' => RedirectIfSignedIn::class,
            'api.token' => AuthenticateApiToken::class,
        ]);

        // Tenant DB must be connected before route-model binding resolves
        // tenant models (users, companies, sites).
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: InitializeTenancy::class,
        );

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
