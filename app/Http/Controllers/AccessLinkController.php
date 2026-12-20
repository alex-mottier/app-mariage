<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\AcceptAccessLink;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page « Accepter » d'un lien d'accès (tâche 22c2, S1, S11), hôte `app`.
 *
 * - GET `/invitation/{token}` : n'ouvre ni jeton ni base, ne lit rien du lien ; même page pour un jeton valide ou non. Un robot
 *   d'aperçu qui l'ouvre, mille fois, n'use donc rien. Le jeton n'est pas dans les props (l'adresse suffit).
 * - POST `/invitation/{token}` : seul à consommer. Sans compte connecté, le visiteur passe par la connexion puis revient au GET (le
 *   jeton reste dans l'adresse mémorisée côté serveur, jamais dans un `Referer`). Un compte à adresse non vérifiée passe par la vérification.
 * - Jeton inconnu, mal formé, expiré, déjà utilisé : un seul refus, redirection vers `/invitation/indisponible` (aucun oracle). Compte
 *   déjà membre : retour à l'accueil, sans consommer le lien.
 * Les en-têtes `noindex` et `no-referrer` et la limite de débit sont posés par les middlewares de route.
 */
final readonly class AccessLinkController
{
    public function show(): Response
    {
        return Inertia::render('auth/access-link');
    }

    public function unusable(): Response
    {
        return Inertia::render('auth/access-link-unusable');
    }

    public function accept(Request $request, AcceptAccessLink $accept, string $token): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            $request->session()->put('url.intended', route('access-link.show', ['token' => $token]));

            return redirect()->route('login');
        }

        if (! $user->hasVerifiedEmail()) {
            $request->session()->put('url.intended', route('access-link.show', ['token' => $token]));

            return redirect()->route('verification.notice');
        }

        try {
            $wedding = $accept($user, $token);
        } catch (AccessLinkRefused $refused) {
            return $refused->rule() === 'already_member'
                ? redirect()->route('dashboard')
                : redirect()->route('access-link.unusable');
        }

        return redirect()->route('wedding.home', ['wedding' => $wedding->slug]);
    }
}
