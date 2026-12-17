<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Core\Public\Data\EventListData;
use App\Domains\Guests\Public\Data\HouseholdEventsData;
use App\Domains\Guests\Public\Data\PersonEventExceptionData;

/**
 * Query : la section « Événements » de la fiche d'une personne (tâche 24d) : celle de son foyer (`ShowHouseholdEvents`),
 * réduite à cette personne, sans les identifiants des autres membres. Une personne ou un foyer inconnu, supprimé ou d'un autre
 * mariage rend `null`, sans oracle (S5). Ne lire que pour `events.manage` : c'est à l'appelant de le vérifier (S8).
 */
final readonly class ShowPersonEvents
{
    public function __construct(private ShowHouseholdEvents $household) {}

    public function __invoke(string $householdId, string $personId, ?EventListData $events = null, ?GroupMembershipsData $memberships = null): ?HouseholdEventsData
    {
        $data = ($this->household)($householdId, $events, $memberships);

        if ($data === null || ! array_key_exists($personId, $data->eventIdsByPerson)) {
            return null;
        }

        return new HouseholdEventsData(
            $data->events,
            [$personId => $data->eventIdsByPerson[$personId]],
            array_values(array_filter($data->exceptions, fn (PersonEventExceptionData $exception): bool => $exception->personId === $personId)),
        );
    }
}
