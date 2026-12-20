<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\AcceptAccessLink;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Page « Accepter » d'un lien d'accès (tâche 22c2, S1, S11), hôte `app`.
 *
 * - GET `/invitation/{token}` : n'ouvre ni jeton ni base, ne lit rien du lien ; même page pour un jeton valide ou non. Un robot
 *   d'aperçu qui l'ouvre, mille fois, n'use donc rien. Le jeton n'est pas dans les props (l'adresse suffit).
 * - POST `/invitation/{token}` : seul à consommer. Sans compte connecté, le visiteur passe par la connexion puis revient au GET (le
 *   jeton reste chiffré en session sous une clé à part, valable 15 min, jamais dans l'adresse mémorisée ni dans un `Referer`). Un compte à adresse non vérifiée passe par la vérification.
 * - Jeton inconnu, mal formé, expiré, déjà utilisé : un seul refus, redirection vers `/invitation/indisponible` (aucun oracle). Compte
 *   déjà membre : retour à l'accueil, sans consommer le lien.
 * Les en-têtes `noindex` et `no-referrer` et la limite de débit sont posés par les middlewares de route.
 */
final readonly class AccessLinkController
{
    /** Clé de session du jeton en attente (chiffré, jamais dans `url.intended` : A2 de la relecture sécurité). */
    private const PENDING_KEY = 'access_link.pending';

    /** Durée (en secondes) pendant laquelle un jeton en attente peut être repris après la connexion. */
    private const PENDING_TTL = 900;

    public function show(): Response
    {
        return Inertia::render('auth/access-link');
    }

    public function unusable(): Response
    {
        return Inertia::render('auth/access-link-unusable');
    }

    /**
     * Retour de la connexion : lit une seule fois le jeton gardé chiffré en session, refuse au-delà de 15 min, puis renvoie au GET
     * du lien, où il faut cliquer « Accepter » (A2).
     */
    public function resume(Request $request): RedirectResponse
    {
        $payload = $request->session()->pull(self::PENDING_KEY);

        if (is_string($payload)) {
            try {
                $data = json_decode(Crypt::decryptString($payload), true, 4, JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                $data = null;
            }

            if (is_array($data) && is_string($data['token'] ?? null) && is_int($data['at'] ?? null) && now()->getTimestamp() - $data['at'] <= self::PENDING_TTL) {
                return redirect()->route('access-link.show', ['token' => $data['token']]);
            }
        }

        return redirect()->route('access-link.unusable');
    }

    public function accept(Request $request, AcceptAccessLink $accept, string $token): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            $this->remember($request, $token);

            return redirect()->route('login');
        }

        if (! $user->hasVerifiedEmail()) {
            $this->remember($request, $token);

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

    private function remember(Request $request, string $token): void
    {
        $request->session()->put(self::PENDING_KEY, Crypt::encryptString(json_encode(['token' => $token, 'at' => now()->getTimestamp()], JSON_THROW_ON_ERROR)));
        $request->session()->put('url.intended', route('access-link.resume'));
    }
}
