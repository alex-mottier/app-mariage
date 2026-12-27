<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Support\Hosts\ClientKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * `password-reset` (tâche 23c2, A2, S19) : limite de débit de « mot de passe oublié » (`password.email`) et de la
 * réinitialisation (`password.update`), que Fortify ne limite pas. Par IP (ramenée par `ClientKey`, IPv6 sur son /64) et par
 * adresse saisie, 5 par minute et 20 par heure, un compteur par route : sans limite, la mesure du temps de réponse ou du
 * blocage par compte du broker se répète à grande échelle. L'adresse n'est lue que si c'est une chaîne (m254).
 *
 * Un blocage écrit un événement de plateforme `password_reset.throttled` (nom de la route seulement, jamais l'adresse ni le
 * jeton, aucun acteur : une adresse saisie n'en est pas un), au plus une fois par minute, par route et par IP. Fournisseur à
 * part, closure statique sans état capturé (Octane) ; entrée de la liste blanche de `TenancyRuntimeTest`.
 */
final class PasswordResetRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('password-reset', static function (Request $request): array {
            $route = $request->routeIs('password.update') ? 'password.update' : 'password.email';
            $ip = ClientKey::of((string) $request->ip());
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            $blocked = static function (Request $request, array $headers) use ($route, $ip): never {
                RateLimiter::attempt('password-reset-audit|'.$route.'|'.$ip, 1, static function () use ($request, $route): void {
                    app(RecordPlatformAuditEvent::class)(PlatformAuditAction::PasswordResetThrottled, $request, null, ['limiter' => $route]);
                }, 60);

                throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
            };

            $limits = [
                Limit::perMinute(5)->by($route.'|ip|'.$ip)->response($blocked),
                Limit::perHour(20)->by($route.'|ip-hour|'.$ip)->response($blocked),
            ];

            if ($email !== '') {
                $limits[] = Limit::perMinute(5)->by($route.'|email|'.$email)->response($blocked);
                $limits[] = Limit::perHour(20)->by($route.'|email-hour|'.$email)->response($blocked);
            }

            return $limits;
        });
    }
}
