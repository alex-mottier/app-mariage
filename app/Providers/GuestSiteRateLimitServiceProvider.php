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
        RateLimiter::for('guest-site', static fn (Request $request): Limit => Limit::perMinute(max(1, config()->integer('hosts.guest_rate_limit', 120)))
            ->by('guest-site|'.self::clientKey((string) $request->ip())));
    }

    /**
     * IPv4 inchangée, IPv4 mappée en IPv6 ramenée à l'IPv4, autre IPv6 ramenée à son préfixe /64 : un attaquant qui
     * dispose d'un /64 n'a qu'un compteur (et n'écrit qu'une entrée de cache).
     */
    private static function clientKey(string $ip): string
    {
        $packed = inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
