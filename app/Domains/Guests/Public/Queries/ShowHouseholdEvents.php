<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Data\HouseholdEventsData;
use App\Domains\Guests\Public\Data\PersonEventExceptionData;

/**
 * Query : la section « Événements » du panneau d'un foyer du mariage du contexte (tâche 27c). Aucune règle de plus : qui est
 * invité à quoi vient d'`InvitedEvents`, les exceptions de la table de la tâche 27b. Un foyer inconnu, mal formé, supprimé ou
 * d'un autre mariage rend `null`, sans oracle (S5). Ne lire que pour `events.manage` : c'est à l'appelant de le vérifier (S8).
 */
final readonly class ShowHouseholdEvents
{
    public function __construct(private InvitedEvents $invited, private ListEvents $events) {}

    public function __invoke(string $householdId): ?HouseholdEventsData
    {
        $invited = ($this->invited)($householdId);

        if ($invited === null) {
            return null;
        }

        $events = ($this->events)()->events;
        $personIds = array_map(strval(...), array_keys($invited->eventIdsByPerson));
        $eventIds = array_map(fn (EventData $event): string => $event->id, $events);
        $exceptions = [];

        if ($personIds !== [] && $eventIds !== []) {
            foreach (EventPersonException::query()->whereIn('person_id', $personIds)->whereIn('event_id', $eventIds)->orderBy('id')->get() as $exception) {
                $exceptions[] = new PersonEventExceptionData($exception->person_id, $exception->event_id, $exception->invited);
            }
        }

        return new HouseholdEventsData($events, $invited->eventIdsByPerson, $exceptions);
    }
}
