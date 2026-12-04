<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use App\Domains\Access\Public\Permission;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * Chaque route d'un mariage du back-office (`/w/{wedding}/…`) déclare sa Policy (S9) : un middleware `can:<permission>`
 * dont la permission est au catalogue. Refus par défaut : une route sans `can` est une infraction, sauf si elle est
 * dans {@see self::MEMBER_ONLY}, liste blanche **explicite** des routes qui n'exigent que l'appartenance (déjà vérifiée
 * par `wedding.context`, ability `access-wedding`), jamais une permission fine.
 */
final class BackOfficeRouteAuthorization
{
    /**
     * Nom de route => raison. Ajouter une entrée est une décision de sécurité à justifier en relecture.
     *
     * @var array<string, string>
     */
    public const MEMBER_ONLY = [
        'wedding.home' => 'accueil : prochaine action et compte à rebours, aucune donnée sensible (la tâche 66 filtrera chaque montant par budget.view)',
        'wedding.pin' => 'épingle le mariage pour le compte lui-même : préférence personnelle, aucune donnée du mariage',
        'wedding.unpin' => 'désépingle le mariage pour le compte lui-même : préférence personnelle, aucune donnée du mariage',
    ];

    /**
     * @return list<string> `METHOD uri` des routes en infraction
     */
    public static function violations(Router $router): array
    {
        // Le noyau HTTP synchronise alias et groupes vers le routeur à sa construction.
        app(HttpKernel::class);

        $found = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'w/{wedding}')) {
                continue;
            }

            if (self::isAuthorized($router, $route) || array_key_exists((string) $route->getName(), self::MEMBER_ONLY)) {
                continue;
            }

            $found[] = $route->methods()[0].' '.$route->uri();
        }

        return $found;
    }

    private static function isAuthorized(Router $router, Route $route): bool
    {
        $prefix = Authorize::class.':';

        foreach ($router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()) as $entry) {
            if (! is_string($entry) || ! str_starts_with($entry, $prefix)) {
                continue;
            }

            // `Authorize:ability[,model…]` : seule une permission du catalogue compte, pas une ability inventée.
            $ability = explode(',', substr($entry, strlen($prefix)))[0];

            if (Permission::tryFrom($ability) !== null) {
                return true;
            }
        }

        return false;
    }
}
