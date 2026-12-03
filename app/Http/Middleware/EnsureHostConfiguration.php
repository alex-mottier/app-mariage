<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Hosts\HostsConfiguration;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde de configuration des hôtes (ADR 003), hors `local` et `testing` : chaque requête échoue (500, message
 * explicite dans les journaux) tant que les hôtes sont absents, dupliqués, ou que le domaine invités n'est pas
 * distinct de celui du back-office. Y compris `/up` : le healthcheck du déploiement échoue visiblement.
 *
 * Choix : à la requête et non au démarrage de l'application. Un échec au démarrage casserait `artisan`
 * (`package:discover` pendant le build de l'image, migrations, `optimize`) et la CI, qui n'ont aucun hôte à servir.
 * Les processus sans HTTP (worker, scheduler) sont couverts par `php artisan hosts:check`, lancée par l'entrypoint.
 */
class EnsureHostConfiguration
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment(HostsConfiguration::EXEMPT_ENVIRONMENTS)) {
            $problems = HostsConfiguration::problems();

            if ($problems !== []) {
                throw new RuntimeException(HostsConfiguration::message($problems));
            }
        }

        return $next($request);
    }
}
