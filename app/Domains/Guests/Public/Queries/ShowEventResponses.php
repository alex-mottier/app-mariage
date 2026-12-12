<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Queries\ListGroupsOfPeople;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Queries\ShowEvent;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Data\EventResponseRowData;
use App\Domains\Guests\Public\Data\EventResponsesData;
use App\Domains\Guests\Public\Data\EventResponseStatus;

/**
 * Query : qui vient, qui ne vient pas et qui n'a pas répondu à un événement du mariage du contexte (tâche 35a, S5, S8, m134).
 * Les invités sont ceux de `InvitedEvents` (groupe convié ou exception positive, l'exception négative l'emporte ; un +1 part de
 * la personne qui l'amène), pour tout le mariage en quelques requêtes. Une personne ou un foyer supprimé n'est jamais compté, ni
 * la réponse d'une personne qui n'est plus invitée. Un événement inconnu, mal formé, supprimé ou d'un autre mariage rend `null`
 * (404, sans oracle). Renvoie un DTO sans contact ni santé.
 */
final readonly class ShowEventResponses
{
    public function __construct(private ShowEvent $events, private ListGroupsOfPeople $groups) {}

    public function __invoke(string $eventId): ?EventResponsesData
    {
        $eventId = strtolower($eventId);
        $event = ($this->events)($eventId);

        if ($event === null) {
            return null;
        }

        $households = Household::query()->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $people = Person::query()->whereIn('household_id', $households->keys()->all())->get();
        $personIds = array_values($people->map(fn (Person $person): string => $person->id)->all());

        $invitedGroups = [];

        foreach (EventGroupInvitation::query()->where('event_id', $eventId)->get() as $invitation) {
            $invitedGroups[$invitation->group_id] = true;
        }

        $exceptions = EventPersonException::query()->where('event_id', $eventId)->pluck('invited', 'person_id')->all();
        $groupsOf = ($this->groups)($personIds);

        $invited = [];

        // Les +1 en dernier : ils partent de la décision prise pour la personne qui les amène.
        foreach ([...$people->whereNull('plus_one_of')->all(), ...$people->whereNotNull('plus_one_of')->all()] as $person) {
            $isInvited = $person->plus_one_of !== null && isset($invited[$person->plus_one_of]);

            foreach ($groupsOf[$person->id] ?? [] as $groupId) {
                $isInvited = $isInvited || isset($invitedGroups[$groupId]);
            }

            if (isset($exceptions[$person->id])) {
                $isInvited = (bool) $exceptions[$person->id];
            }

            if ($isInvited) {
                $invited[$person->id] = true;
            }
        }

        $answers = [];

        if ($invited !== []) {
            foreach (Attendance::query()->where('event_id', $eventId)->whereIn('person_id', array_keys($invited))->get() as $attendance) {
                $answers[$attendance->person_id] = $attendance;
            }
        }

        $counts = [EventResponseStatus::Yes->value => 0, EventResponseStatus::No->value => 0, EventResponseStatus::Pending->value => 0];
        $rows = [];

        foreach ($people->filter(fn (Person $person): bool => isset($invited[$person->id])) as $person) {
            $answer = $answers[$person->id] ?? null;
            $status = match ($answer?->status) {
                AttendanceStatus::Yes => EventResponseStatus::Yes,
                AttendanceStatus::No => EventResponseStatus::No,
                null => EventResponseStatus::Pending,
            };
            $counts[$status->value]++;
            $household = $households[$person->household_id];
            $rows[] = new EventResponseRowData(
                $person->id,
                trim($person->first_name.' '.($person->last_name ?? '')),
                $household->id,
                $household->name,
                $status,
                $answer?->updated_at?->toIso8601String(),
            );
        }

        usort($rows, fn (EventResponseRowData $a, EventResponseRowData $b): int => [$a->householdName, $a->householdId, $a->name, $a->personId] <=> [$b->householdName, $b->householdId, $b->name, $b->personId]);

        return new EventResponsesData(
            $event,
            $counts[EventResponseStatus::Yes->value],
            $counts[EventResponseStatus::No->value],
            $counts[EventResponseStatus::Pending->value],
            $rows,
        );
    }
}
