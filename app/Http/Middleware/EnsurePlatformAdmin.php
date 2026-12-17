<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\AdminTotp;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Console plateforme (S11) : la requête exige le garde `admin` ET `is_platform_admin`, revérifié à chaque requête (un
 * droit retiré coupe la session en cours), et le code à deux étapes validé dans cette session (23a1). Sinon : la session `admin` est fermée et la requête va à la connexion de la
 * console, jamais à celle du back-office. À poser sur toute route de `routes/admin.php` hors connexion.
 */
final readonly class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('admin');
        $user = $guard->user();

        // Le garde ne s'ouvre qu'après le code à deux étapes (23a1) ; le repère de session et le secret confirmé sont
        // revérifiés ici, pour qu'une ouverture du garde par un autre chemin ne suffise pas.
        $verified = $request->session()->get(AdminTotpController::VERIFIED) === true
            && $user instanceof User
            && app(AdminTotp::class)->isEnrolled($user);

        if (! $user instanceof User || ! $user->is_platform_admin || ! $verified) {
            if ($user !== null) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->guest(route('admin.login'));
        }

        // Compte de la console pour le reste de la requête : `$request->user()` lit le garde par défaut, pas `admin`.
        Auth::shouldUse('admin');

        return $next($request);
    }
}
