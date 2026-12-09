<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * `guests-write` (m62, tâche 26) : limite de débit des écritures du module Invités (foyers, groupes), **par compte et par
 * mariage** : un compte qui a deux mariages a deux compteurs, un autre compte du même mariage a le sien. Dépassement : 429.
 * Utile aussi à la sécurité : chaque refus de droits écrit une ligne d'audit (m45). La clé vient du slug de l'URL (le
 * paramètre n'est pas encore lié au moment du middleware, mais peut l'être : les deux cas sont gérés). Fournisseur à part :
 * la clé du limiteur est un compteur de requêtes, jamais une donnée du mariage, d'où l'entrée de la liste blanche de
 * `TenancyRuntimeTest`. Closure statique, aucun état capturé (Octane).
 */
final class GuestWriteRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('guests-write', static function (Request $request): Limit {
            $wedding = $request->route('wedding');
            $slug = $wedding instanceof Wedding ? $wedding->slug : (is_string($wedding) ? $wedding : '');
            $user = $request->user();
            $who = $user instanceof User ? $user->id : (string) $request->ip();

            return Limit::perMinute(config()->integer('guests.write_rate_limit', 60))->by("guests-write|{$who}|{$slug}");
        });
    }
}
