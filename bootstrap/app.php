<?php

declare(strict_types=1);

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Trois groupes de routes, un par hôte (ADR 003). Un groupe dont l'hôte n'est pas configuré n'existe pas.
            Route::middleware('web')
                ->domain(config()->string('hosts.app'))
                ->group(base_path('routes/web.php'));

            if (is_string($admin = config('hosts.admin'))) {
                Route::middleware('web')
                    ->domain($admin)
                    ->group(base_path('routes/admin.php'));
            }

            if (is_string($guestDomain = config('hosts.guest_domain'))) {
                Route::middleware('web')
                    ->domain('{slug}.'.$guestDomain)
                    ->where(['slug' => config()->string('hosts.slug_pattern')])
                    ->group(base_path('routes/guest.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
