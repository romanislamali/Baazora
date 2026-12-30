<?php

use App\Http\Controllers\TlsCheckController;
use App\Http\Middleware\BindSessionToTenant;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        using: function (): void {
            // Answers on any host, without needing a tenant.
            Route::get('/up', fn () => response()->noContent(200));
            Route::get('/internal/tls-check', TlsCheckController::class);

            Route::middleware('web')
                ->domain(config('tenancy.central_domain'))
                ->group(base_path('routes/central.php'));

            // Every other host must resolve to a tenant.
            Route::middleware('tenant')->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [ContentSecurityPolicy::class]);
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->homeUrl());

        // The tenant must be known before route models are loaded.
        $middleware->group('tenant', [
            ResolveTenant::class,
            'web',
            BindSessionToTenant::class,
            'throttle:storefront',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
