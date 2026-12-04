<?php

declare(strict_types=1);

namespace App\Support\Hosts;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;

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
    /**
     * En mode « hot » (`pnpm dev`), `HttpGateway` envoie TOUTE page au point d'accès SSR de Vite, qui ne charge que
     * l'entrée du back-office : une page invité y serait rendue par un composant du back-office. Hors du back-office, pas
     * de SSR en hot (la page se rend côté navigateur) ; le SSR par hôte n'existe qu'avec les bundles compilés.
     *
     * @param  array<string, mixed>  $page
     */
    public function dispatch(array $page, ?Request $request = null): ?Response
    {
        if (Vite::isRunningHot() && HostGroup::fromHost(($request ?? request())->getHost()) !== HostGroup::BackOffice) {
            return null;
        }

        return parent::dispatch($page, $request);
    }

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
