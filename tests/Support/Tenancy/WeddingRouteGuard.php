<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Domains\Core\Internal\Wedding;
use App\Http\Middleware\ResolveBackOfficeWedding;
use App\Http\Middleware\ResolveGuestWedding;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use ReflectionNamedType;

/**
 * Détecte les routes qui manipulent un `Wedding` sans la porte du contexte (S5) : paramètre `{wedding}` dans l'URI,
 * ou action dont la signature reçoit un `Wedding` (quel que soit le nom du paramètre). Les middlewares sont ceux
 * que le routeur exécutera vraiment (alias résolus, `withoutMiddleware` retiré), pas la liste déclarée.
 *
 * Règle : une route back-office exige `auth` et `wedding.context` ; une route invité exige `wedding.guest`.
 */
final class WeddingRouteGuard
{
    /**
     * @return list<string> `METHOD uri` des routes en infraction
     */
    public static function violations(Router $router): array
    {
        // Le noyau HTTP synchronise alias, groupes et priorités vers le routeur à sa construction.
        app(HttpKernel::class);

        $found = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (! self::touchesWedding($route)) {
                continue;
            }

            $middleware = $router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());
            $isGuest = str_contains((string) $route->getDomain(), '{slug}');

            $guarded = $isGuest
                ? in_array(ResolveGuestWedding::class, $middleware, true)
                : in_array(ResolveBackOfficeWedding::class, $middleware, true) && in_array(Authenticate::class, $middleware, true);

            if (! $guarded) {
                $found[] = $route->methods()[0].' '.$route->uri();
            }
        }

        return $found;
    }

    private static function touchesWedding(Route $route): bool
    {
        if (str_contains($route->uri(), '{wedding}')) {
            return true;
        }

        foreach ($route->signatureParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && is_a($type->getName(), Wedding::class, true)) {
                return true;
            }
        }

        return false;
    }
}
