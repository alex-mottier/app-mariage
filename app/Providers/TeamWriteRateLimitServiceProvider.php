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
 * `team-write` (m45, tâche 55a) : limite de débit des routes d'octroi et de retrait de droits de l'équipe, **par compte et par
 * mariage** (comme `guests-write`, plus bas). Chaque refus de droits écrit une ligne d'audit : sans limite, un compte pourrait
 * remplir le journal. À poser sur toute route qui appelle `GrantPermission`, `RevokePermission` ou une Action d'équipe
 * (`throttle:team-write`). Fournisseur à part : la clé du limiteur est un compteur de requêtes, jamais une donnée du mariage,
 * d'où l'entrée de la liste blanche de `TenancyRuntimeTest`. Closure statique, aucun état capturé (Octane).
 */
final class TeamWriteRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('team-write', static function (Request $request): Limit {
            $wedding = $request->route('wedding');
            $slug = $wedding instanceof Wedding ? $wedding->slug : (is_string($wedding) ? $wedding : '');
            $user = $request->user();
            $who = $user instanceof User ? $user->id : (string) $request->ip();

            return Limit::perMinute(config()->integer('guests.team_write_rate_limit', 20))->by("team-write|{$who}|{$slug}");
        });
    }
}
