<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domains\Compliance\Public\Actions\RecordPlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Connexion de la console plateforme (tâche 22a, S11). Garde `admin` seul, jamais `web` ; la condition
 * `is_platform_admin` fait partie de la recherche du compte, donc un compte ordinaire, un mauvais mot de passe et un
 * compte inconnu reçoivent exactement la même réponse. Pas de « Se souvenir de moi » (AdminGuard). Le mot de passe seul
 * n'ouvre jamais la console (tâche 23a1) : il met le compte « en attente » dans la session de `admin.`, et seul le code
 * à deux étapes (AdminTotpController) ouvre le garde.
 */
final readonly class AdminSessionController
{
    public function __construct(private RecordPlatformAuditEvent $audit) {}

    public function create(): Response|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.home');
        }

        return Inertia::render('login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $provider = Auth::guard('admin')->getProvider();
        $lookup = ['email' => $credentials['email'], 'is_platform_admin' => true];

        // Temps de réponse constant (A2) : compte inconnu, ordinaire ou mauvais mot de passe ne se distinguent pas au chrono.
        $user = app(Timebox::class)->call(function () use ($provider, $lookup, $credentials): ?User {
            $user = $provider->retrieveByCredentials($lookup);

            return $user instanceof User && $provider->validateCredentials($user, ['password' => $credentials['password']]) ? $user : null;
        }, 200_000);

        if (! $user instanceof User) {
            // Sans `attempt()`, les événements `Attempting`/`Failed` du garde ne partent pas : l'audit se fait ici (m284).
            // Jamais le mot de passe ni l'adresse en clair (compte inconnu) : empreinte seulement.
            ($this->audit)(PlatformAuditAction::LoginFailed, $request, null, ['email_fp' => RecordPlatformAuditEvent::fingerprint($credentials['email'])]);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Sans `attempt()`, le ré-hachage du mot de passe (coût, algorithme) ne se fait plus tout seul (m284).
        $provider->rehashPasswordIfRequired($user, ['password' => $credentials['password']]);
        ($this->audit)(PlatformAuditAction::LoginSucceeded, $request, $user);

        // Fixation de session (S3) : nouvel identifiant dès le mot de passe ; le garde reste fermé jusqu'au code.
        $request->session()->regenerate();
        $request->session()->put(AdminTotpController::PENDING, ['user_id' => $user->id, 'at' => time(), 'attempts' => 0]);

        return redirect()->route('admin.totp');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Après `invalidate()` : le drapeau vit dans la nouvelle session (A1, comme LogoutResponse).
        Inertia::clearHistory();

        return redirect()->route('admin.login');
    }
}
