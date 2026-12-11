<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Domains\Guests\Public\Actions\SetCompanion;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
use App\Domains\Guests\Public\Queries\GreetHousehold;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Http\Data\GuestRsvpRoutesData;
use App\Http\Data\GuestWeddingData;
use App\Http\Requests\SetCompanionRequest;
use App\Http\Requests\SubmitRsvpRequest;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Envoi des réponses d'un foyer (tâche 32a, S3, S5, S12, m102) : POST `/repondre`. Le foyer est celui de la session invité
 * (`HouseholdGuard`), jamais un champ de la requête. Sans session de foyer : 403, rien n'est écrit. Réponse refusée par les règles
 * du serveur : 422 avec l'erreur `answers` (`closed` : date limite passée ; `refused` : tout le reste, sans détail). Succès : 303
 * vers l'écran (`show`, tâche 32b) qui affiche la confirmation. `show` : GET sans effet de bord (S1), lit le foyer de la session ;
 * sans foyer reconnu, retour à l'accueil. Les adresses d'action sont passées en props (relatives, jamais en dur côté client, m122) ;
 * les props sont des DTO sans santé ni coordonnées (S8, S12).
 */
final readonly class GuestRsvpController
{
    private const string SENT = 'guest.rsvp.sent';

    public function __construct(
        private WeddingContext $context,
        private HouseholdGuard $guard,
        private SubmitRsvp $submit,
        private SetCompanion $setCompanion,
        private ShowHouseholdRsvp $show,
        private GreetHousehold $greet,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $householdId = $this->guard->id();
        $wedding = $this->context->wedding();
        $form = $householdId === null ? null : ($this->show)($householdId);

        if ($householdId === null || $form === null) {
            return redirect()->route('guest.home', ['slug' => $wedding->slug], 303);
        }

        return Inertia::render('rsvp', [
            'wedding' => GuestWeddingData::fromWedding($wedding),
            'household' => ($this->greet)($householdId),
            'form' => $form,
            'sent' => (bool) $request->session()->pull(self::SENT, false),
            'routes' => new GuestRsvpRoutesData(
                submit: route('guest.rsvp.submit', ['slug' => $wedding->slug], false),
                companion: route('guest.rsvp.companion', ['slug' => $wedding->slug], false),
                forget: route('guest.household.forget', ['slug' => $wedding->slug], false),
                home: route('guest.home', ['slug' => $wedding->slug], false),
            ),
        ]);
    }

    public function submit(SubmitRsvpRequest $request): RedirectResponse
    {
        $householdId = $this->guard->id();

        abort_if($householdId === null, 403);

        try {
            ($this->submit)($householdId, $request->answers());
        } catch (RsvpRefused $refused) {
            throw ValidationException::withMessages(['answers' => $refused->reason === RsvpRefusal::Closed ? 'closed' : 'refused']);
        }

        $request->session()->put(self::SENT, true);

        return redirect()->route('guest.rsvp', ['slug' => $this->context->wedding()->slug], 303);
    }

    /**
     * Accompagnant (32d) : POST `/repondre/accompagnant`. Le foyer est celui de la session, jamais un champ ; la personne qui amène
     * le +1 est cherchée dans ce foyer par l'Action. Refus : 422 avec l'erreur `companion` (`closed`, `full`, `name`, `refused`,
     * sans détail sur l'accord). Succès : 303 vers l'écran, qui montre le +1 dans le récap des événements.
     */
    public function companion(SetCompanionRequest $request): RedirectResponse
    {
        $householdId = $this->guard->id();

        abort_if($householdId === null, 403);

        try {
            ($this->setCompanion)($householdId, $request->personId(), $request->companion());
        } catch (RsvpRefused $refused) {
            throw ValidationException::withMessages(['companion' => match ($refused->reason) {
                RsvpRefusal::Closed => 'closed',
                RsvpRefusal::Full => 'full',
                RsvpRefusal::InvalidName => 'name',
                RsvpRefusal::Refused => 'refused',
            }]);
        }

        return redirect()->route('guest.rsvp', ['slug' => $this->context->wedding()->slug], 303);
    }
}
