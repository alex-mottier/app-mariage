<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use App\Support\Hosts\ClientKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Limites de débit de la page d'acceptation d'un lien d'accès (tâche 22c2, S1, S11, m319), hôte `app`.
 * `access-link-page` : le GET, par adresse IP. `access-link-accept` : le POST « Accepter », par compte **et** par IP (un seul
 * compte qui change d'adresse, ou plusieurs comptes derrière une adresse, sont freinés). L'IP est ramenée par `ClientKey`
 * (IPv6 sur son /64). Un dépassement écrit un événement de plateforme `access_link.throttled` (nom du limiteur seulement,
 * jamais le jeton, jamais l'adresse du lien), au plus une fois par minute, limiteur et IP : une attaque ne remplit pas le journal.
 * Fournisseur à part : la clé est un compteur de requêtes, jamais une donnée de mariage (liste blanche de `TenancyRuntimeTest`).
 * Closures statiques, aucun état capturé (Octane).
 */
final class AccessLinkRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('access-link-page', static function (Request $request): Limit {
            $ip = ClientKey::of((string) $request->ip());

            return Limit::perMinute(max(1, config()->integer('hosts.access_link_page_rate_limit', 30)))
                ->by('access-link-page|'.$ip)
                ->response(self::blocked('access-link.page', $ip));
        });

        RateLimiter::for('access-link-accept', static function (Request $request): array {
            $ip = ClientKey::of((string) $request->ip());
            $user = $request->user();
            $limits = [
                Limit::perMinute(max(1, config()->integer('hosts.access_link_accept_ip_rate_limit', 20)))
                    ->by('access-link-accept-ip|'.$ip)
                    ->response(self::blocked('access-link.accept', $ip)),
            ];

            if ($user instanceof User) {
                $limits[] = Limit::perMinute(max(1, config()->integer('hosts.access_link_accept_user_rate_limit', 10)))
                    ->by('access-link-accept-user|'.$user->id)
                    ->response(self::blocked('access-link.accept', $ip));
            }

            return $limits;
        });
    }

    private static function blocked(string $limiter, string $ip): \Closure
    {
        return static function (Request $request, array $headers) use ($limiter, $ip): never {
            RateLimiter::attempt('access-link-audit|'.$limiter.'|'.$ip, 1, static function () use ($request, $limiter): void {
                app(RecordPlatformAuditEvent::class)(PlatformAuditAction::AccessLinkThrottled, $request, $request->user(), ['limiter' => $limiter]);
            }, 60);

            throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
        };
    }
}
