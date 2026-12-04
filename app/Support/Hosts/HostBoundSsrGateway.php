<?php

declare(strict_types=1);

namespace App\Support\Hosts;

use Inertia\Ssr\HttpGateway;

/**
 * SSR par groupe d'hôtes (ADR 003 et 005). Chaque entrée Vite a SON bundle SSR et SON serveur Node : le site invité
 * est rendu par le bundle invité (`bootstrap/ssr-guest`, `inertia.ssr.guest_url`), le back-office par le bundle du
 * back-office (`inertia.ssr.url`). La console admin n'a pas de SSR (voir `AppServiceProvider::configureSsr`).
 * Une page n'est donc jamais rendue par le composant d'un autre hôte, même si deux pages portent le même nom.
 *
 * L'hôte est lu dans la requête courante à chaque appel : aucune propriété ne le garde (Octane, S6).
 */
class HostBoundSsrGateway extends HttpGateway
{
    public function getProductionUrl(string $path = '/'): string
    {
        $key = $this->isGuestRequest() ? 'inertia.ssr.guest_url' : 'inertia.ssr.url';
        $base = config($key);

        return rtrim(is_string($base) ? $base : 'http://127.0.0.1:13714', '/').'/'.ltrim($path, '/');
    }

    protected function bundleExists(): bool
    {
        if (! $this->isGuestRequest()) {
            return parent::bundleExists();
        }

        $bundle = config('inertia.ssr.guest_bundle');

        return is_string($bundle) && is_file($bundle);
    }

    private function isGuestRequest(): bool
    {
        return HostGroup::fromHost(request()->getHost()) === HostGroup::Guest;
    }
}
