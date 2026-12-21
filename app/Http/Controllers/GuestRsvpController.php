<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
use App\Domains\Guests\Public\Queries\GreetHousehold;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Http\Data\GuestRsvpRoutesData;
use App\Http\Data\GuestWeddingData;
use App\Http\Requests\SubmitRsvpRequest;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Envoi des réponses d'un foyer, accompagnants compris (tâches 32a et 32d, S3, S5, S12, m102) : POST `/repondre`. Le foyer est celui de la session invité
 * (`HouseholdGuard`), jamais un champ de la requête. Sans session de foyer : 403, rien n'est écrit. Réponse refusée par les règles
 * du serveur : 422 avec l'erreur `answers` (`closed` : date limite passée ; `refused` : tout le reste, sans détail). Succès : 303
 * vers l'écran (`show`, tâche 32b) qui affiche la confirmation. `show` : GET sans effet de bord (S1), lit le foyer de la session ;
 * sans foyer reconnu, retour à l'accueil. Les adresses d'action sont passées en props (relatives, jamais en dur côté client, m122) ;
 * les props sont des DTO sans coordonnées (S8) ni valeur de santé, seulement « allergie renseignée » (S12, m88).
 * Allergies (34b2) : l'écriture santé a sa propre limite par foyer et par heure (limiteur `guest-health`, `hosts.guest_health_rate_limit`, m378), comptée à chaque envoi qui en porte ; un refus s'affiche sur `health.<personId>` avec le motif (`RsvpRefusal::Health*`), jamais la valeur.
 */
final readonly class GuestRsvpController
{
    private const string SENT = 'guest.rsvp.sent';

    public function __construct(
        private WeddingContext $context,
        private HouseholdGuard $guard,
        private SubmitRsvp $submit,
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
            ($this->submit)($householdId, $request->answers(), $request->companions(), $request->health());
        } catch (RsvpRefused $refused) {
            if ($refused->personId !== null && str_starts_with($refused->reason->value, 'health_')) {
                throw ValidationException::withMessages(['health.'.$refused->personId => $refused->reason->value]);
            }

            // Un refus d'accompagnant (32d) s'affiche sur le champ de la personne qui l'amène ; la date limite, sur tout l'envoi.
            if ($refused->personId !== null && $refused->reason !== RsvpRefusal::Closed) {
                throw ValidationException::withMessages(['companions.'.$refused->personId => match ($refused->reason) {
                    RsvpRefusal::Full => 'full',
                    RsvpRefusal::InvalidName => 'name',
                    default => 'refused',
                }]);
            }

            throw ValidationException::withMessages(['answers' => $refused->reason === RsvpRefusal::Closed ? 'closed' : 'refused']);
        }

        $request->session()->put(self::SENT, true);

        return redirect()->route('guest.rsvp', ['slug' => $this->context->wedding()->slug], 303);
    }
}
