<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\HouseholdGuard;
use App\Domains\Guests\Public\Data\RsvpEventAnswerData;
use App\Domains\Guests\Public\Data\RsvpPersonData;
use App\Domains\Guests\Public\Queries\GreetHousehold;
use App\Domains\Guests\Public\Queries\ShowHouseholdRsvp;
use App\Http\Data\GuestHomeRoutesData;
use App\Http\Data\GuestRsvpStatusData;
use App\Http\Data\GuestWeddingData;
use App\Support\Tenancy\WeddingContext;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accueil du site du mariage (tâches 30 et 31c). Le mariage vient du contexte posé par `wedding.guest`, jamais du
 * paramètre de route (S5). `household` (prénoms du foyer de la session) n'existe que pour un foyer reconnu à cette
 * requête (S3, S8) ; les balises d'aperçu restent génériques (S1, m94) : elles ne lisent jamais la session. `routes` : adresses relatives des actions de
 * la page (m122), fournies par le serveur pour qu'un renommage de route ne casse pas un bouton en silence.
 */
final readonly class GuestHomeController
{
    public function __construct(
        private WeddingContext $context,
        private HouseholdGuard $guard,
        private GreetHousehold $greet,
        private ShowHouseholdRsvp $showRsvp,
    ) {}

    public function __invoke(): Response
    {
        $householdId = $this->guard->id();
        $weddingSlug = $this->context->wedding()->slug;
        $form = $householdId === null ? null : ($this->showRsvp)($householdId);

        return Inertia::render('home', [
            'wedding' => GuestWeddingData::fromWedding($this->context->wedding()),
            'household' => $householdId === null ? null : ($this->greet)($householdId),
            // Bouton « Répondre » (32b) : absent sans événement ouvert aux réponses ; `answered` le change en « Modifier ».
            'rsvp' => $form === null ? null : new GuestRsvpStatusData(
                open: $form->open,
                answered: collect($form->people)->contains(fn (RsvpPersonData $person): bool => collect($person->answers)->contains(fn (RsvpEventAnswerData $answer): bool => $answer->status !== null)),
            ),
            'routes' => new GuestHomeRoutesData(
                forget: route('guest.household.forget', ['slug' => $weddingSlug], false),
                rsvp: route('guest.rsvp', ['slug' => $weddingSlug], false),
            ),
        ]);
    }
}
