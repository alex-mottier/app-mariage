<?php

declare(strict_types=1);

use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Actions\RemoveMember;
use App\Domains\Access\Public\Actions\RevokePermission;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/*
 * Tâche 55b1 (m151, S9) : toute route qui mène à une écriture d'équipe porte `throttle:team-write`. Les routes sont cherchées
 * par l'action qu'elles appellent (le source du contrôleur ou de la closure), jamais par leur nom : une route ajoutée sans
 * limite de débit fait échouer ce test.
 */

const TEAM_WRITE_ACTIONS = [GrantPermission::class, RevokePermission::class, RemoveMember::class];

/** Le source du code d'une route : la méthode du contrôleur et sa classe, ou la closure. */
function routeSource(LaravelRoute $route): string
{
    $action = $route->getAction('uses');

    if ($action instanceof Closure) {
        $function = new ReflectionFunction($action);
        $lines = file((string) $function->getFileName()) ?: [];

        return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
    }

    $class = $route->getControllerClass();

    return $class === null ? '' : (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());
}

/** @return list<LaravelRoute> */
function teamWriteRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        static function (LaravelRoute $route): bool {
            $source = routeSource($route);

            foreach (TEAM_WRITE_ACTIONS as $action) {
                if (str_contains($source, class_basename($action))) {
                    return true;
                }
            }

            return false;
        },
    ));
}

/** @return list<string> */
function unthrottled(array $routes): array
{
    return array_values(array_map(
        static fn (LaravelRoute $route): string => implode('|', $route->methods()).' '.$route->uri(),
        array_filter($routes, static fn (LaravelRoute $route): bool => ! in_array('throttle:team-write', $route->gatherMiddleware(), true)),
    ));
}

it('puts throttle:team-write on every route that reaches a team write', function (): void {
    // m193 : sans route trouvée, le test passerait à vide.
    expect(teamWriteRoutes())->not->toBeEmpty()
        ->and(unthrottled(teamWriteRoutes()))->toBe([]);
});

it('finds a route by the action it calls, whatever its name, and flags it without the limiter', function (): void {
    Route::middleware(['web', 'auth'])->post('w/{wedding}/probe-remove', function (): void {
        app(RemoveMember::class);
    })->name('whatever');
    Route::middleware(['web', 'auth', 'throttle:team-write'])->post('w/{wedding}/probe-revoke', function (): void {
        app(RevokePermission::class);
    });
    Route::middleware(['web', 'auth'])->post('w/{wedding}/probe-other', function (): string {
        return 'nothing';
    });

    expect(unthrottled(teamWriteRoutes()))->toBe(['POST w/{wedding}/probe-remove']);
});
