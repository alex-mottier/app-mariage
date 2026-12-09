<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * `guest-site` (tâche 28c, m40, S2) : requêtes par minute et par adresse IP sur tout le groupe invité, 404 compris, tous
 * les sites confondus (une IP qui essaie mille slugs n'a qu'un compteur). Réglage : `hosts.guest_rate_limit`
 * (`GUEST_RATE_LIMIT`). La tâche 31b ajoute une limite plus stricte sur `/i/*` par un autre limiteur. La clé est un
 * compteur de requêtes, jamais une donnée de mariage, d'où l'entrée de la liste blanche de `TenancyRuntimeTest`.
 * Closure statique, aucun état capturé (Octane).
 */
final class GuestSiteRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('guest-site', static fn (Request $request): Limit => Limit::perMinute(config()->integer('hosts.guest_rate_limit', 120))
            ->by('guest-site|'.$request->ip()));
    }
}
