<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Models\User;
use App\Support\Hosts\ClientKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * `admin-login` (tâche 22a, S11, S19) : limite de débit de la connexion de la console, par adresse e-mail et IP (5 par minute)
 * et par IP seule (20 par minute, tous comptes). L'IP est ramenée par `ClientKey` (IPv6 sur son /64, A1 de 23a3). Fournisseur à part : la clé est un compteur de requêtes, jamais une donnée de
 * mariage (entrée de la liste blanche de `TenancyRuntimeTest`). Closure statique, aucun état capturé (Octane).
 *
 * L'adresse n'est lue que si c'est une chaîne (`email[]=x` ne doit pas donner une 500). Un blocage est journalisé (tâche 23a3,
 * m252), avec une valeur `admin-login.totp` à l'étape du code (m289 : mot de passe déjà juste, signe d'un compte compromis), au plus une fois par minute et par IP : une attaque ne remplit pas le journal.
 */
final class AdminLoginRateLimitServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('admin-login', static function (Request $request): array {
            $ip = ClientKey::of((string) $request->ip());
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower($email) : '';
            $blocked = static function (Request $request, array $headers) use ($ip): never {
                RateLimiter::attempt('admin-login-audit|'.$ip, 1, static function () use ($request): void {
                    $totpStep = $request->routeIs('admin.totp.store');
                    app(RecordPlatformAuditEvent::class)(PlatformAuditAction::LoginThrottled, $request, $totpStep ? self::pendingAccount($request) : null, ['limiter' => $totpStep ? 'admin-login.totp' : 'admin-login']);
                }, 60);

                throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
            };

            return [
                Limit::perMinute(5)->by('admin-login|'.$email.'|'.$ip)->response($blocked),
                Limit::perMinute(20)->by('admin-login-ip|'.$ip)->response($blocked),
            ];
        });
    }

    /**
     * Compte dont le mot de passe vient d'être jugé juste, en attente du code (m336) : c'est lui qui essaie des codes, on le
     * nomme sur l'événement. Rien n'est connu à l'étape du mot de passe : une adresse saisie n'est pas un acteur.
     */
    private static function pendingAccount(Request $request): ?User
    {
        $pending = $request->session()->get(AdminTotpController::PENDING);
        $id = is_array($pending) ? ($pending['user_id'] ?? null) : null;
        $user = is_string($id) ? Auth::guard('admin')->getProvider()->retrieveById($id) : null;

        return $user instanceof User && $user->is_platform_admin ? $user : null;
    }
}
