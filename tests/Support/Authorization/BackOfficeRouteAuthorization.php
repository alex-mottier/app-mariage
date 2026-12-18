<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use App\Domains\Access\Public\Permission;
use App\Http\Middleware\ResolveBackOfficeWedding;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tests\Support\Tenancy\WeddingRouteGuard;

/**
 * Chaque route d'un mariage du back-office déclare sa Policy (S9) : un middleware `can:<permission>`
 * dont la permission est au catalogue. Refus par défaut : une route sans `can` est une infraction, sauf si elle est
 * dans {@see self::MEMBER_ONLY}, liste blanche **explicite** des routes qui n'exigent que l'appartenance (déjà vérifiée
 * par `wedding.context`, ability `access-wedding`), jamais une permission fine.
 */
final class BackOfficeRouteAuthorization
{
    /**
     * Nom de route => méthode, URI et raison. L'exemption ne vaut que si le nom, la méthode **et** l'URI correspondent :
     * une autre route qui reprendrait le nom n'est pas exemptée. Ajouter une entrée est une décision de sécurité à
     * justifier en relecture.
     *
     * @var array<string, array{method: string, uri: string, reason: string}>
     */
    public const MEMBER_ONLY = [
        'wedding.home' => ['method' => 'GET', 'uri' => 'w/{wedding}', 'reason' => 'accueil : prochaine action et compte à rebours, aucune donnée sensible (la tâche 66 filtrera chaque montant par budget.view)'],
        'wedding.pin' => ['method' => 'POST', 'uri' => 'w/{wedding}/pin', 'reason' => 'épingle le mariage pour le compte lui-même : préférence personnelle, aucune donnée du mariage'],
        'wedding.unpin' => ['method' => 'POST', 'uri' => 'w/{wedding}/unpin', 'reason' => 'désépingle le mariage pour le compte lui-même : préférence personnelle, aucune donnée du mariage'],
        'wedding.audit-log' => ['method' => 'GET', 'uri' => 'w/{wedding}/audit-log', 'reason' => 'journal d\'audit : réservé aux mariés par AuditEventPolicy::viewAny (IsCoupleMember), appelée par la Query ListAuditLog (refus 403) ; aucune permission fine ne l\'ouvre (S9, S12)'],
    ];

    /**
     * Toute route du back-office qui touche un mariage : `ResolveBackOfficeWedding` dans ses middlewares résolus, ou
     * paramètre/type `Wedding` hors hôte invité ({@see WeddingRouteGuard::touchesWedding()}), quel que soit son préfixe d'URI.
     *
     * @return list<string> `METHOD uri` des routes en infraction
     */
    public static function violations(Router $router): array
    {
        // Le noyau HTTP synchronise alias et groupes vers le routeur à sa construction.
        app(HttpKernel::class);

        $found = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (! self::isBackOfficeWeddingRoute($router, $route)) {
                continue;
            }

            if (self::isAuthorized($router, $route) || self::isMemberOnly($route)) {
                continue;
            }

            $found[] = $route->methods()[0].' '.$route->uri();
        }

        return $found;
    }

    private static function isBackOfficeWeddingRoute(Router $router, Route $route): bool
    {
        if (str_contains((string) $route->getDomain(), '{slug}')) {
            return false;
        }

        $middleware = $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());

        return in_array(ResolveBackOfficeWedding::class, $middleware, true) || WeddingRouteGuard::touchesWedding($route);
    }

    private static function isMemberOnly(Route $route): bool
    {
        $exemption = self::MEMBER_ONLY[(string) $route->getName()] ?? null;

        return $exemption !== null
            && $route->uri() === $exemption['uri']
            && in_array($exemption['method'], $route->methods(), true);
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
