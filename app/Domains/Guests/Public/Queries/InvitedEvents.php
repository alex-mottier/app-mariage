<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Queries\ListGroupsOfPeople;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Data\InvitedEventsData;
use Illuminate\Support\Str;

/**
 * Query : les événements auxquels un foyer du mariage du contexte est invité (tâche 27b ; lue par la réponse en ligne et le
 * site du mariage). Une personne est invitée à un événement si l'un de ses groupes y est convié, ou par une exception positive ;
 * une exception négative l'emporte sur le groupe. Une personne sans groupe n'a que ses exceptions positives. Les événements
 * supprimés, ceux d'un autre mariage et les personnes supprimées n'y figurent jamais (S5 : tout est lu dans le mariage du
 * contexte). Le +1 d'une personne (32c1) est invité exactement aux événements de celle qui l'amène, ses propres exceptions s'y ajoutent ; ses groupes éventuels s'y ajoutent. Un foyer inconnu, mal formé, supprimé ou d'un autre mariage rend `null`, sans oracle. Renvoie un DTO.
 */
final readonly class InvitedEvents
{
    public function __construct(private ListEvents $events, private ListGroupsOfPeople $groups) {}

    public function __invoke(string $householdId): ?InvitedEventsData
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
        $bringerOf = $people->whereNotNull('plus_one_of')->mapWithKeys(fn (Person $person): array => [$person->id => (string) $person->plus_one_of])->all();
        $events = ($this->events)()->events;
        $eventIds = array_map(fn (EventData $event): string => $event->id, $events);

        $groupsOfPeople = ($this->groups)($personIds);
        $groupIds = array_values(array_unique(array_merge([], ...array_values($groupsOfPeople))));

        /** @var array<string, array<string, true>> $eventsOfGroup */
        $eventsOfGroup = [];

        if ($groupIds !== [] && $eventIds !== []) {
            foreach (EventGroupInvitation::query()->whereIn('group_id', $groupIds)->whereIn('event_id', $eventIds)->get() as $invitation) {
                $eventsOfGroup[$invitation->group_id][$invitation->event_id] = true;
            }
        }

        /** @var array<string, array<string, bool>> $exceptions */
        $exceptions = [];

        if ($personIds !== [] && $eventIds !== []) {
            foreach (EventPersonException::query()->whereIn('person_id', $personIds)->whereIn('event_id', $eventIds)->get() as $exception) {
                $exceptions[$exception->person_id][$exception->event_id] = $exception->invited;
            }
        }

        $byPerson = [];
        $invitedAnywhere = [];

        // Un +1 (32c1) part des événements de la personne qui l'amène, calculés d'abord : rien n'est copié, donc rien à entretenir.
        foreach ([...array_diff($personIds, array_keys($bringerOf)), ...array_intersect($personIds, array_keys($bringerOf))] as $personId) {
            $invited = [];

            if (isset($bringerOf[$personId])) {
                $invited = array_fill_keys($byPerson[$bringerOf[$personId]] ?? [], true);
            }

            foreach ($groupsOfPeople[$personId] ?? [] as $groupId) {
                $invited += $eventsOfGroup[$groupId] ?? [];
            }

            foreach ($exceptions[$personId] ?? [] as $eventId => $isInvited) {
                if ($isInvited) {
                    $invited[$eventId] = true;
                } else {
                    unset($invited[$eventId]);
                }
            }

            $byPerson[$personId] = array_values(array_filter($eventIds, fn (string $id): bool => isset($invited[$id])));
            $invitedAnywhere += $invited;
        }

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
