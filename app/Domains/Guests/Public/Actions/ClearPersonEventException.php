<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Queries\FindEventId;
use App\Domains\Guests\Internal\EventPersonException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : retire l'exception d'une personne pour un événement du mariage du contexte (tâche 27b ; appelée par la route `wedding.events.people.clear`, tâche 27c,
 * qui exige `events.manage` et `throttle:guests-write` ; l'Action elle-même ne vérifie aucun droit) : la personne suit de nouveau son groupe. Mêmes relectures que `SetPersonEventException` (m84, S5) ; idempotent.
 *
 * @throws ModelNotFoundException
 */
final readonly class ClearPersonEventException
{
    public function __construct(private FindEventId $events) {}

    public function __invoke(string $eventId, string $personId): void
    {
        $eventId = ($this->events)($eventId) ?? throw (new ModelNotFoundException)->setModel(Event::class);
        $personId = SetPersonEventException::personId($personId);

        EventPersonException::query()->where('event_id', $eventId)->where('person_id', $personId)->delete();
    }
}
