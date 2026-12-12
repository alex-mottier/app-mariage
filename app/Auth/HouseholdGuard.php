<?php

declare(strict_types=1);

namespace App\Auth;

use App\Domains\Access\Public\Data\ResolvedInvitationToken;
use App\Domains\Access\Public\Queries\IsInvitationLinkActive;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Garde `guest` du site du mariage (tâche 31a, S3) : le foyer vient de la session de l'hôte invité, jamais du garde `web`
 * ni d'un cookie « se souvenir de moi ». À chaque lecture dans une requête (résultat gardé sur la requête, pas sur le
 * garde : en mode worker le garde survit aux requêtes), la session est revérifiée : le mariage du sous-domaine doit être
 * celui du foyer, le lien ne doit être ni révoqué ni remplacé, le foyer ne doit pas être supprimé. Sinon l'identité est
 * retirée de la session et la requête est anonyme (fail-closed). `open()` fixe l'identité après `regenerate()` (fixation).
 */
final class HouseholdGuard implements Guard
{
    private const string LINK = 'guest.link';

    private const string HOUSEHOLD = 'guest.household';

    private const string WEDDING = 'guest.wedding';

    private const string MEMO = 'guest.household.memo';

    public function user(): ?GuestHousehold
    {
        return $this->identity();
    }

    /** Le foyer de la session (même chose que `user()`, typé : le contrat `Guard` le déclare en `Authenticatable`). */
    public function household(): ?GuestHousehold
    {
        return $this->identity();
    }

    private function identity(): ?GuestHousehold
    {
        $request = request();

        if ($request->attributes->has(self::MEMO)) {
            $memo = $request->attributes->get(self::MEMO);

            return $memo instanceof GuestHousehold ? $memo : null;
        }

        $identity = $this->load($request);
        $request->attributes->set(self::MEMO, $identity ?? false);

        return $identity;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return ! $this->check();
    }

    public function id(): ?string
    {
        return $this->identity()?->householdId;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validate(array $credentials = []): bool
    {
        return false;
    }

    public function hasUser(): bool
    {
        return $this->check();
    }

    public function setUser(Authenticatable $user): static
    {
        return $this;
    }

    /**
     * Ouvre la session du foyer : nouvel identifiant de session (S3, fixation) puis identité du lien.
     */
    public function open(Request $request, ResolvedInvitationToken $resolved): void
    {
        $session = $request->session();
        $session->regenerate();
        $session->put([
            self::LINK => $resolved->linkId,
            self::HOUSEHOLD => $resolved->householdId,
            self::WEDDING => $resolved->weddingId,
        ]);
        $request->attributes->remove(self::MEMO);
    }

    /**
     * Oublie le foyer (« Ce n'est pas vous ? », tâche 31c) sans toucher au reste de la session.
     */
    public function forget(?Request $request = null): void
    {
        $request ??= request();

        if ($request->hasSession()) {
            $request->session()->forget([self::LINK, self::HOUSEHOLD, self::WEDDING]);
        }

        $request->attributes->remove(self::MEMO);
    }

    /**
     * « Ce n'est pas vous ? » (tâche 31c) : session invalidée (vidée, nouvel identifiant, nouveau jeton CSRF), pas seulement
     * le foyer oublié : un téléphone prêté ne garde rien de la visite.
     */
    public function close(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $request->attributes->remove(self::MEMO);
    }

    private function load(Request $request): ?GuestHousehold
    {
        if (! $request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $link = $session->get(self::LINK);
        $household = $session->get(self::HOUSEHOLD);
        $wedding = $session->get(self::WEDDING);

        if (! is_string($link) || ! is_string($household) || ! is_string($wedding)) {
            return null;
        }

        $context = app(WeddingContext::class);

        if (! $context->has() || $context->id() !== $wedding || ! app(IsInvitationLinkActive::class)($link, $household)) {
            $this->forget($request);
            // m162 : l'identité vient d'être retirée (lien révoqué ou remplacé, foyer supprimé) ; sur un téléphone partagé,
            // le bouton retour ne doit pas réafficher les prénoms déjà vus.
            Inertia::clearHistory();

            return null;
        }

        return new GuestHousehold($household, $wedding, $link);
    }
}
