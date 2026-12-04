<?php

declare(strict_types=1);

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Tests\Support\Authorization\BackOfficeRouteAuthorization;

/*
 * S9 (tâche 20) : test d'archi des routes (il lit le routeur démarré, donc dans la suite Feature, comme
 * WeddingRouteGuard) : chaque route d'un mariage du back-office a sa Policy, refus par défaut.
 */

it('has a permission policy (can:<permission>) on every wedding route of the back-office, or an explicit member-only exemption', function (): void {
    expect(BackOfficeRouteAuthorization::violations(app(Router::class)))->toBe([]);
});

it('only exempts member-only routes that exist', function (): void {
    $names = collect(app(Router::class)->getRoutes()->getRoutes())->map(fn ($route) => $route->getName())->all();

    foreach (BackOfficeRouteAuthorization::MEMBER_ONLY as $name => $exemption) {
        $route = app(Router::class)->getRoutes()->getByName($name);

        expect($names)->toContain($name)
            ->and($route?->uri())->toBe($exemption['uri'])
            ->and($route?->methods())->toContain($exemption['method']);
    }
});

it('detects a wedding route without a policy, with an unknown ability, or with the policy removed', function (): void {
    Route::middleware(['auth', 'wedding.context'])->get('w/{wedding}/probe-none', fn () => 'x');
    Route::middleware(['auth', 'wedding.context', 'can:invented.thing'])->get('w/{wedding}/probe-unknown', fn () => 'x');
    Route::middleware(['auth', 'wedding.context', 'can:guests.view'])->withoutMiddleware('can:guests.view')->get('w/{wedding}/probe-removed', fn () => 'x');
    Route::middleware(['auth', 'wedding.context', 'can:guests.view'])->get('w/{wedding}/probe-ok', fn () => 'x');

    expect(BackOfficeRouteAuthorization::violations(app(Router::class)))
        ->toBe(['GET w/{wedding}/probe-none', 'GET w/{wedding}/probe-unknown', 'GET w/{wedding}/probe-removed']);
});

it('selects back-office wedding routes by middleware or Wedding parameter, not by the w/ URI prefix', function (): void {
    Route::middleware(['auth', 'wedding.context'])->get('x/{wedding}/probe-prefix', fn () => 'x');
    Route::middleware(['auth', 'wedding.context'])->get('probe-no-param/{other}', fn () => 'x');
    Route::middleware(['auth', 'wedding.context', 'can:guests.view'])->get('x/{wedding}/probe-prefix-ok', fn () => 'x');

    expect(BackOfficeRouteAuthorization::violations(app(Router::class)))
        ->toBe(['GET x/{wedding}/probe-prefix', 'GET probe-no-param/{other}']);
});

it('exempts a member-only route only when name, method and URI all match', function (): void {
    Route::middleware(['auth', 'wedding.context'])->get('w/{wedding}/budget-probe', fn () => 'x')->name('wedding.home');
    Route::middleware(['auth', 'wedding.context'])->get('w/{wedding}/pin', fn () => 'x')->name('wedding.pin');

    expect(BackOfficeRouteAuthorization::violations(app(Router::class)))
        ->toBe(['GET w/{wedding}/budget-probe', 'GET w/{wedding}/pin']);
});
