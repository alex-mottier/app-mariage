<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Core\Internal\Person;

/**
 * La règle d'invitation, en un seul endroit (tâches 27b, 32c1, 35b) : une personne est invitée à un événement si l'un de ses
 * groupes y est convié, ou par une exception positive ; une exception négative l'emporte sur le groupe. Le +1 part des
 * événements de celle qui l'amène (rien n'est copié). Lit le mariage du contexte (scope des modèles, S5) en deux requêtes, quel
 * que soit le nombre de personnes ; l'appelant fournit les groupes de ces personnes, qu'il a déjà lus.
 */
final readonly class EventInvitations
{
    /**
     * @param  iterable<Person>  $people
     * @param  list<string>  $eventIds  les événements à considérer (ceux du mariage, non supprimés)
     * @param  array<string, list<string>>  $groupsOfPeople  identifiants de groupes par personne
     * @return array<string, list<string>> identifiants d'événements par personne (dans l'ordre de `$eventIds`), pour chaque personne donnée
     */
    public function __invoke(iterable $people, array $eventIds, array $groupsOfPeople): array
    {
        $personIds = [];
        $bringerOf = [];

        foreach ($people as $person) {
            $personIds[] = $person->id;

            if ($person->plus_one_of !== null) {
                $bringerOf[$person->id] = (string) $person->plus_one_of;
            }
        }

        $groupIds = array_values(array_unique(array_merge([], ...array_values(array_map(fn (string $id): array => $groupsOfPeople[$id] ?? [], $personIds)))));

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

        // Un +1 part des événements de la personne qui l'amène, calculés d'abord.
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
        }

        return $byPerson;
    }
}
