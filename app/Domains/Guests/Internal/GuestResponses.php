<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Guests\Public\Data\GuestResponseStatus;

/**
 * Où en sont les réponses de chaque personne et de chaque foyer (tâche 35b, S5 : mariage du contexte seulement). Une personne
 * doit répondre à chaque événement ouvert aux réponses auquel elle est invitée (règle d'`EventInvitations`, +1 compris) ; elle
 * a répondu quand chacun a une ligne `attendances` (oui ou non). Trois requêtes quel que soit le nombre de personnes (invitations,
 * exceptions, réponses). Ne lit ni santé ni coordonnées.
 */
final readonly class GuestResponses
{
    public function __construct(private EventInvitations $invitations) {}

    /**
     * @param  iterable<Person>  $people  toutes les personnes du mariage
     * @param  list<EventData>  $events  les événements du mariage
     * @param  array<string, list<string>>  $groupsOfPeople
     * @return array{people: array<string, GuestResponseStatus>, households: array<string, array{status: GuestResponseStatus, answered: int, total: int}>}
     */
    public function __invoke(iterable $people, array $events, array $groupsOfPeople): array
    {
        $open = [];

        foreach ($events as $event) {
            if ($event->rsvpEnabled) {
                $open[] = $event->id;
            }
        }

        $invited = ($this->invitations)($people, $open, $groupsOfPeople);
        $answers = [];

        if ($open !== []) {
            foreach (Attendance::query()->whereIn('event_id', $open)->get(['person_id', 'event_id']) as $attendance) {
                $answers[$attendance->person_id][$attendance->event_id] = true;
            }
        }

        $statuses = [];
        $households = [];

        foreach ($people as $person) {
            $mine = $invited[$person->id] ?? [];
            $status = match (true) {
                $mine === [] => GuestResponseStatus::None,
                array_diff($mine, array_keys($answers[$person->id] ?? [])) === [] => GuestResponseStatus::Answered,
                default => GuestResponseStatus::Pending,
            };
            $statuses[$person->id] = $status;
            $households[$person->household_id] ??= ['status' => GuestResponseStatus::None, 'answered' => 0, 'total' => 0];

            if ($status !== GuestResponseStatus::None) {
                $households[$person->household_id]['total']++;
                $households[$person->household_id]['answered'] += $status === GuestResponseStatus::Answered ? 1 : 0;
            }
        }

        foreach ($households as $id => $summary) {
            $households[$id]['status'] = match (true) {
                $summary['total'] === 0 => GuestResponseStatus::None,
                $summary['answered'] === $summary['total'] => GuestResponseStatus::Answered,
                default => GuestResponseStatus::Pending,
            };
        }

        return ['people' => $statuses, 'households' => $households];
    }
}
