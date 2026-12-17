<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Access\Public\Queries\ListGroupsOfPeople;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Data\EventListData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\EventInvitations;
use App\Domains\Guests\Public\Data\InvitedEventsData;
use Illuminate\Support\Str;

/**
 * Query : les événements auxquels un foyer du mariage du contexte est invité (tâche 27b ; lue par la réponse en ligne et le
 * site du mariage). Une personne est invitée à un événement si l'un de ses groupes y est convié, ou par une exception positive ;
 * une exception négative l'emporte sur le groupe. Une personne sans groupe n'a que ses exceptions positives. Les événements
 * supprimés, ceux d'un autre mariage et les personnes supprimées n'y figurent jamais (S5 : tout est lu dans le mariage du
 * contexte). Le +1 d'une personne (32c1) est invité exactement aux événements de celle qui l'amène, ses propres exceptions s'y ajoutent ; ses groupes éventuels s'y ajoutent. Un foyer inconnu, mal formé, supprimé ou d'un autre mariage rend `null`, sans oracle. Renvoie un DTO. Un appelant qui a déjà lu les événements les passe (`$events`), comme les groupes (`$memberships`), pour ne pas les relire (m112, m126).
 */
final readonly class InvitedEvents
{
    public function __construct(private ListEvents $events, private ListGroupsOfPeople $groups, private EventInvitations $invitations) {}

    public function __invoke(string $householdId, ?EventListData $events = null, ?GroupMembershipsData $memberships = null): ?InvitedEventsData
    {
        $householdId = strtolower($householdId);

        if (! Str::isUuid($householdId)) {
            return null;
        }

        $household = Household::query()->find($householdId);

        if (! $household instanceof Household) {
            return null;
        }

        $people = Person::query()->where('household_id', $household->id)->orderBy('id')->get();
        /** @var list<string> $personIds */
        $personIds = array_values($people->map(fn (Person $person): string => $person->id)->all());
        $events = ($events ?? ($this->events)())->events;
        $eventIds = array_map(fn (EventData $event): string => $event->id, $events);

        $byPerson = ($this->invitations)($people, $eventIds, $memberships === null ? ($this->groups)($personIds) : $memberships->groupIdsByPerson);
        $invitedAnywhere = array_fill_keys(array_merge([], ...array_values($byPerson)), true);

        $ordered = [];

        foreach ($personIds as $personId) {
            $ordered[$personId] = $byPerson[$personId];
        }

        return new InvitedEventsData(
            array_values(array_filter($events, fn (EventData $event): bool => isset($invitedAnywhere[$event->id]))),
            $ordered,
        );
    }
}
