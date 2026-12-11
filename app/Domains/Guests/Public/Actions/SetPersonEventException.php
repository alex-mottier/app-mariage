<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Queries\ListGroupsOfPeople;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Queries\FindEventId;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Exceptions\RedundantEventException;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/**
 * Action : pose l'exception d'une personne pour un événement du mariage du contexte (tâche 27b ; appelée par la route `wedding.events.people.except`, tâche 27c,
 * qui exige `events.manage` et `throttle:guests-write` ; l'Action elle-même ne vérifie aucun droit). `$invited` vrai : invitée en plus de son groupe ; faux : pas invitée malgré son groupe. Remplace
 * l'exception précédente. L'événement (non supprimé) et la personne sont relus en base dans le mariage du contexte, et ce
 * sont ces identifiants-là qui sont écrits (m84, S5) ; inconnus ou d'un autre mariage : `ModelNotFoundException` (404).
 *
 * @throws ModelNotFoundException
 */
final readonly class SetPersonEventException
{
    public function __construct(private SerializedPerWedding $serialized, private FindEventId $events, private ListGroupsOfPeople $groups) {}

    public function __invoke(string $eventId, string $personId, bool $invited): void
    {
        $eventId = ($this->events)($eventId) ?? throw (new ModelNotFoundException)->setModel(Event::class);
        $personId = self::personId($personId);

        ($this->serialized)('event-invitations', function () use ($eventId, $personId, $invited): void {
            if ($invited === $this->invitedWithoutException($eventId, $personId)) {
                throw RedundantEventException::sameAsGroups();
            }

            $exception = EventPersonException::query()->where('event_id', $eventId)->where('person_id', $personId)->first() ?? new EventPersonException;
            $exception->event_id = $eventId;
            $exception->person_id = $personId;
            $exception->invited = $invited;
            $exception->save();
        });
    }

    /**
     * Ce que la personne serait sans exception : par ses groupes, et pour un +1 (32c1) d'abord comme la personne qui l'amène
     * (exception de celle-ci comprise).
     */
    private function invitedWithoutException(string $eventId, string $personId): bool
    {
        if ($this->invitedByGroups($eventId, $personId)) {
            return true;
        }

        $bringerId = Person::query()->whereKey($personId)->value('plus_one_of');

        if (! is_string($bringerId)) {
            return false;
        }

        $bringerException = EventPersonException::query()->where('event_id', $eventId)->where('person_id', $bringerId)->value('invited');

        return is_bool($bringerException) || is_int($bringerException) ? (bool) $bringerException : $this->invitedByGroups($eventId, $bringerId);
    }

    /** La personne est-elle invitée à l'événement par l'un de ses groupes ? */
    private function invitedByGroups(string $eventId, string $personId): bool
    {
        $groupIds = ($this->groups)([$personId])[$personId] ?? [];

        return $groupIds !== [] && EventGroupInvitation::query()->where('event_id', $eventId)->whereIn('group_id', $groupIds)->exists();
    }

    /**
     * L'identifiant, relu en base, d'une personne non supprimée du mariage du contexte (partagé avec `ClearPersonEventException`).
     *
     * @throws ModelNotFoundException
     */
    public static function personId(string $personId): string
    {
        $personId = strtolower($personId);
        $id = Str::isUuid($personId) ? Person::query()->whereKey($personId)->value('id') : null;

        return is_string($id) ? strtolower($id) : throw (new ModelNotFoundException)->setModel(Person::class);
    }
}
