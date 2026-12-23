<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\HouseholdGuard;
use App\Support\Hosts\ClientKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * `guest-site` (tâche 28c, m40, S2) : requêtes par minute et par adresse IP sur tout le groupe invité, 404 compris, tous
 * les sites confondus (une IP qui essaie mille slugs n'a qu'un compteur). Réglage : `hosts.guest_rate_limit`
 * (`GUEST_RATE_LIMIT`). `guest-invitation` (tâche 31b, S2) : limite plus stricte sur `/i/*` seul, par IP aussi (`hosts.guest_invitation_rate_limit`, `GUEST_INVITATION_RATE_LIMIT`). `guest-rsvp` (tâche 32a) : envois de réponses (`POST /repondre`), par IP (`hosts.guest_rsvp_rate_limit`, `GUEST_RSVP_RATE_LIMIT`), plus une limite par heure et par foyer de la session (tâche 32b, m135 : `hosts.guest_rsvp_household_rate_limit`, `GUEST_RSVP_HOUSEHOLD_RATE_LIMIT`). La clé est un
 * compteur de requêtes, jamais une donnée de mariage, d'où l'entrée de la liste blanche de `TenancyRuntimeTest`.
 * Closure statique, aucun état capturé (Octane).
 */
final class GuestSiteRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('guest-site', static fn (Request $request): Limit => Limit::perMinute(max(1, config()->integer('hosts.guest_rate_limit', 120)))
            ->by('guest-site|'.ClientKey::of((string) $request->ip())));

        RateLimiter::for('guest-invitation', static fn (Request $request): Limit => Limit::perMinute(max(1, config()->integer('hosts.guest_invitation_rate_limit', 30)))
            ->by('guest-invitation|'.ClientKey::of((string) $request->ip())));

        RateLimiter::for('guest-rsvp', static function (Request $request): array {
            $limits = [Limit::perMinute(max(1, config()->integer('hosts.guest_rsvp_rate_limit', 20)))->by('guest-rsvp|'.ClientKey::of((string) $request->ip()))];
            $householdId = app(HouseholdGuard::class)->id();

            if ($householdId !== null) {
                $limits[] = Limit::perHour(max(1, config()->integer('hosts.guest_rsvp_household_rate_limit', 30)))->by('guest-rsvp-household|'.$householdId);
            }

            return $limits;
        });

        // Allergies (34b2, m378) : par foyer et par heure, seulement pour un envoi qui porte `health` (refusé ou non : un refus répété
        // écrirait sinon une entrée de journal à chaque essai). Les envois sans santé ne comptent pas.
        RateLimiter::for('guest-health', static function (Request $request): Limit {
            $householdId = app(HouseholdGuard::class)->id();

            return $householdId === null || ! $request->has('health')
                ? Limit::none()
                : Limit::perHour(max(1, config()->integer('hosts.guest_health_rate_limit', 10)))->by('guest-health|'.$householdId);
        });
    }
}
