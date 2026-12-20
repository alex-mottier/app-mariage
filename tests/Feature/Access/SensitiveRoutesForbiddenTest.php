<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55a (m110) : un test qui lit la garde d'une route par son nom (`gatherMiddleware`) ne voit pas un `withoutMiddleware`
 * ni une garde posée au mauvais endroit. Ici chaque route du back-office qui déclare `can:<permission>` est appelée en HTTP,
 * par un compte du mariage à qui cette permission est refusée : la réponse est 403, jamais 200, 404 ni une redirection.
 * Une route ajoutée plus tard est couverte sans toucher à ce test.
 *
 * Le compte est un vrai co-organisateur (m152) : `team.manage`, `wedding.export`, `guests.health.view`, `budget.*`… lui sont
 * refusés par son préréglage. Seules les permissions que le préréglage lui donne (dont `guests.edit` et `events.manage`) sont
 * refusées par `Gate::define` (m111 : aucun préréglage plus pauvre n'existe).
 */

/**
 * Les routes du back-office gardées par une permission : [nom ou URI, méthode, URI avec ses paramètres remplis, permission].
 *
 * @return list<array{string, string, string, string}>
 */
function permissionGuardedRoutes(): array
{
    $permissions = array_map(fn (Permission $permission): string => $permission->value, Permission::cases());
    $found = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var LaravelRoute $route */
        if (! str_starts_with($route->uri(), 'w/{wedding}')) {
            continue;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:') && in_array(substr($middleware, 4), $permissions, true)) {
                $uri = (string) preg_replace_callback('/\{(\w+)\??\}/', fn (array $match): string => $match[1] === 'wedding' ? 'alpha' : (string) Str::uuid(), $route->uri());
                $found[] = [$route->getName() ?? $route->uri(), $route->methods()[0], $uri, substr($middleware, 4)];
            }
        }
    }

    return $found;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->user = Membership::factory()->coOrganizer()->create()->user;
    $this->ab->actAsA();
});

it('finds the sensitive routes of the back-office', function (): void {
    $names = array_column(permissionGuardedRoutes(), 0);

    expect($names)->toContain('wedding.groups.store', 'wedding.households.destroy', 'wedding.events.people.except', 'wedding.invitation-link.reveal')
        ->and(count($names))->toBeGreaterThan(20);
});

it('answers 403 over HTTP to every permission-guarded route when the permission is refused', function (): void {
    foreach (MembershipPreset::CoOrganizer->permissions() as $permission) {
        Gate::define($permission->value, fn (): bool => false);
    }

    $this->actingAs($this->user);
    $failures = [];

    foreach (permissionGuardedRoutes() as [$name, $method, $uri, $permission]) {
        $status = $this->json($method === 'HEAD' ? 'GET' : $method, 'https://'.config('hosts.app').'/'.$uri)->getStatusCode();

        if ($status !== 403) {
            $failures[] = "{$name} ({$permission}) answered {$status}";
        }
    }

    expect($failures)->toBe([]);
});

it('still reaches a permission-guarded route with the permission, so the 403 above comes from the guard', function (): void {
    $this->actingAs($this->user)
        ->getJson('https://'.config('hosts.app').'/w/alpha/events')
        ->assertOk();
});
