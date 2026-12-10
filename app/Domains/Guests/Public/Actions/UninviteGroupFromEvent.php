<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Queries\FindGroupId;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Queries\FindEventId;
use App\Domains\Guests\Internal\EventGroupInvitation;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : retire un groupe des invités d'un événement du mariage du contexte (tâche 27b ; la route exige `events.manage`).
 * Mêmes relectures que `InviteGroupToEvent` (m84, S5) ; idempotent. Les exceptions par personne restent : elles sont
 * indépendantes du groupe.
 *
 * @throws ModelNotFoundException
 */
final readonly class UninviteGroupFromEvent
{
    public function __construct(private FindEventId $events, private FindGroupId $groups) {}

    public function __invoke(string $eventId, string $groupId): void
    {
        $eventId = ($this->events)($eventId) ?? throw (new ModelNotFoundException)->setModel(Event::class);
        $groupId = ($this->groups)($groupId) ?? throw new ModelNotFoundException;

        EventGroupInvitation::query()->where('event_id', $eventId)->where('group_id', $groupId)->delete();
    }
}
