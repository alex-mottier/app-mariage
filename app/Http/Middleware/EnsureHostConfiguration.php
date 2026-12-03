<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Hosts\HostsConfigValidator;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde de configuration des hôtes (ADR 003), hors `local` et `testing` : chaque requête échoue (500, message
 * explicite dans les journaux) tant que les hôtes sont absents, dupliqués, ou que le domaine invités n'est pas
 * distinct de celui du back-office. Y compris `/up` : le healthcheck du déploiement échoue visiblement.
 *
 * Choix : à la requête et non au démarrage. Un échec au démarrage casserait `artisan` (`package:discover` pendant
 * le build de l'image, migrations, `optimize`) et le build en CI, qui n'ont aucun hôte à servir.
 */
class EnsureHostConfiguration
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment(['local', 'testing'])) {
            $admin = config('hosts.admin');
            $guestDomain = config('hosts.guest_domain');
            $problems = HostsConfigValidator::problems(
                [
                    'app' => config()->string('hosts.app', ''),
                    'admin' => is_string($admin) ? $admin : null,
                    'guest_domain' => is_string($guestDomain) ? $guestDomain : null,
                    'app_explicit' => config()->boolean('hosts.app_explicit', false),
                ],
                config()->string('app.url'),
            );

            if ($problems !== []) {
                throw new RuntimeException('Configuration des hôtes invalide (ADR 003) : '.implode(' ; ', $problems).'.');
            }
        }

        return $next($request);
    }
}
