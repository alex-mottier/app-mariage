<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\AdminTotp;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Console plateforme (S11) : la requête exige le garde `admin` ET `is_platform_admin`, revérifié à chaque requête (un
 * droit retiré coupe la session en cours), et le code à deux étapes validé dans cette session (23a1). Sinon : la session `admin` est fermée et la requête va à la connexion de la
 * console, jamais à celle du back-office. À poser sur toute route de `routes/admin.php` hors connexion.
 */
final readonly class EnsurePlatformAdmin
{
    /** Inactivité maximale de la console (23a2, m255) ; le back-office garde la durée de `session.lifetime`. */
    public const int IDLE_SECONDS = 1800;

    /** Durée absolue d'une session de la console : au-delà, le code à deux étapes est redemandé. */
    public const int ABSOLUTE_SECONDS = 28800;

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('admin');
        $user = $guard->user();

        // Le garde ne s'ouvre qu'après le code à deux étapes (23a1) ; le repère de session et le secret confirmé sont
        // revérifiés ici, pour qu'une ouverture du garde par un autre chemin ne suffise pas.
        $verified = $request->session()->get(AdminTotpController::VERIFIED) === true
            && $user instanceof User
            && app(AdminTotp::class)->isEnrolled($user)
            && $this->bound($request, $user);

        if (! $user instanceof User || ! $user->is_platform_admin || ! $verified) {
            if ($user !== null) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                Inertia::clearHistory(); // après `invalidate()` (A1)
            }

            return redirect()->guest(route('admin.login'));
        }

        $request->session()->put(AdminTotpController::LAST_ACTIVITY, now()->getTimestamp());

        // Compte de la console pour le reste de la requête : `$request->user()` lit le garde par défaut, pas `admin`.
        Auth::shouldUse('admin');

        // Historique du navigateur chiffré sur toute page de la console (m307) : posé ici une fois pour toutes.
        Inertia::encryptHistory();

        return $next($request);
    }

    /**
     * Session liée au mot de passe et au code à deux étapes d'ouverture (m250), pas inactive depuis plus de 30 minutes ni
     * ouverte depuis plus de 8 heures (m255). Un repère absent (session antérieure à 23a2) vaut refus.
     */
    private function bound(Request $request, User $user): bool
    {
        $session = $request->session();
        $now = now()->getTimestamp();
        $fingerprint = $session->get(AdminTotpController::FINGERPRINT);
        $opened = $session->get(AdminTotpController::OPENED_AT);
        $last = $session->get(AdminTotpController::LAST_ACTIVITY);

        return is_string($fingerprint)
            && hash_equals($fingerprint, app(AdminTotp::class)->sessionFingerprint($user))
            && is_int($opened) && $opened > $now - self::ABSOLUTE_SECONDS
            && is_int($last) && $last > $now - self::IDLE_SECONDS;
    }
}
