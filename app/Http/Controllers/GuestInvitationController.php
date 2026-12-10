<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Domains\Access\Public\Data\ResolvedInvitationToken;
use App\Domains\Access\Public\Queries\ResolveInvitationToken;
use App\Domains\Guests\Public\Actions\RecordAccess;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Échange du lien personnel d'un foyer contre une session du site du mariage (tâche 31a, S1, S2, S3).
 *
 * - GET `/i/{token}` : ne consomme rien. Une visite note « ouvert » au journal (une ligne par foyer et par fenêtre de temps, m93), ouvre la session (nouvel identifiant,
 *   S3) et répond 303 vers l'accueil propre : le jeton ne reste ni dans la barre d'adresse ni dans l'historique (S2).
 *   Un robot d'aperçu connu (décision de `RecordAccess`, m80) note « aperçu », n'ouvre aucune session et ne reçoit que
 *   la page générique (balises OG sans donnée du foyer, S1) avec un bouton.
 * - HEAD `/i/{token}` : répond comme un refus, sans résoudre le jeton, sans écrire ni ouvrir de session (m93).
 * - POST `/i/{token}` (bouton « Ouvrir mon invitation », m81) : ouvre la session, note « ouvert » sans détection d'agent.
 * - Jeton inconnu, mal formé, révoqué, d'un autre mariage ou d'un foyer supprimé : une seule réponse (303 vers
 *   l'accueil), et rien n'est écrit (m92). Le mariage est celui du sous-domaine (contexte), jamais celui du jeton.
 * `Referrer-Policy: no-referrer` est posé par le middleware de route. La limite de débit passe avant (groupe invité).
 */
final readonly class GuestInvitationController
{
    public function __construct(
        private WeddingContext $context,
        private ResolveInvitationToken $resolve,
        private RecordAccess $record,
        private HouseholdGuard $guard,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        // HEAD (m93) : ne résout rien, n'écrit rien, n'ouvre aucune session ; même réponse qu'un refus (m92).
        if ($request->isMethod('HEAD')) {
            return $this->home();
        }

        $resolved = $this->resolveForThisWedding($this->token($request));

        if ($resolved === null) {
            return $this->home();
        }

        $kind = $this->note($resolved, AccessKind::Opened, $request->userAgent());

        return match ($kind) {
            null => $this->home(),
            AccessKind::Preview => Inertia::render('invitation'),
            default => $this->enter($request, $resolved),
        };
    }

    public function open(Request $request): RedirectResponse
    {
        $resolved = $this->resolveForThisWedding($this->token($request));

        if ($resolved === null || $this->note($resolved, AccessKind::Opened, null) === null) {
            return $this->home();
        }

        return $this->enter($request, $resolved);
    }

    /**
     * Par son nom : le paramètre de domaine `{slug}` précède `{token}` dans les arguments positionnels.
     */
    private function token(Request $request): string
    {
        $token = $request->route('token');

        return is_string($token) ? $token : '';
    }

    private function enter(Request $request, ResolvedInvitationToken $resolved): RedirectResponse
    {
        $this->guard->open($request, $resolved);

        return $this->home();
    }

    private function resolveForThisWedding(string $token): ?ResolvedInvitationToken
    {
        $resolved = ($this->resolve)($token);

        if ($resolved === null || ! $resolved->isActive() || $resolved->weddingId !== $this->context->id()) {
            return null;
        }

        return $resolved;
    }

    /**
     * Écrit au journal du mariage du contexte ; `null` si le foyer n'existe plus (supprimé).
     */
    private function note(ResolvedInvitationToken $resolved, AccessKind $kind, ?string $userAgent): ?AccessKind
    {
        try {
            return ($this->record)($resolved->householdId, $kind, $userAgent);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    private function home(): RedirectResponse
    {
        return redirect()->route('guest.home', ['slug' => $this->context->wedding()->slug], 303);
    }
}
