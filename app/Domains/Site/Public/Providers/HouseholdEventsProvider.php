<?php

declare(strict_types=1);

namespace App\Domains\Site\Public\Providers;

use App\Domains\Guests\Public\Queries\InvitedEvents;
use App\Support\Blocks\DataProviderInterface;
use App\Support\Blocks\GuestViewer;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;

/**
 * Données du bloc « Programme » (tâche 38b, S8) : les événements DU FOYER de la session, jamais ceux du mariage entier. Le
 * foyer vient de `GuestViewer` (la session, jamais la requête) ; la liste vient d'`InvitedEvents` (groupes et exceptions, m102).
 * Visiteur anonyme, foyer inconnu ou supprimé : aucun événement. Un événement sans date n'est pas montré (le bloc affiche une heure). Lieu et adresse : vides sauf si `showVenues` vaut `true` (S8).
 */
final readonly class HouseholdEventsProvider implements DataProviderInterface
{
    public function __construct(private WeddingContext $context, private InvitedEvents $invited) {}

    public function key(): string
    {
        return 'household_events';
    }

    public function provide(?GuestViewer $viewer, array $props): array
    {
        $timezone = config()->string('guests.rsvp_timezone', 'Europe/Zurich');

        if ($viewer === null) {
            return ['timezone' => $timezone, 'events' => []];
        }

        if ($viewer->weddingId !== $this->context->id()) {
            throw WeddingContextMismatch::forContextChange($viewer->weddingId, $this->context->id());
        }

        // S8 : le lieu et l'adresse ne partent dans `data-page` que si le bloc les montre (la vue seule ne suffit pas).
        $showVenues = ($props['showVenues'] ?? false) === true;
        $events = [];

        foreach (($this->invited)($viewer->householdId)->events ?? [] as $event) {
            if ($event->startsAt !== null) {
                $events[] = [
                    'id' => $event->id,
                    'name' => $event->name,
                    'startsAt' => $event->startsAt,
                    'endsAt' => $event->endsAt,
                    'venueName' => $showVenues ? ($event->venue ?? '') : '',
                    'venueAddress' => $showVenues ? ($event->address ?? '') : '',
                ];
            }
        }

        return ['timezone' => $timezone, 'events' => $events];
    }
}
