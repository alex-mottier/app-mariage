<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Connexion de la console plateforme (tâche 22a, S11). Garde `admin` seul, jamais `web` ; la condition
 * `is_platform_admin` fait partie de la recherche du compte, donc un compte ordinaire, un mauvais mot de passe et un
 * compte inconnu reçoivent exactement la même réponse. Pas de « Se souvenir de moi » (AdminGuard). Le second facteur
 * (TOTP) arrive avec la tâche 23a.
 */
final readonly class AdminSessionController
{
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

        $attempt = Auth::guard('admin')->attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_platform_admin' => true,
        ]);

        if (! $attempt) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Fixation de session (S3) : nouvel identifiant à la connexion.
        $request->session()->regenerate();

        return redirect()->intended(route('admin.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
