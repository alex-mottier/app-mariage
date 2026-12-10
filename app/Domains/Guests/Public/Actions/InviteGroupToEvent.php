<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Queries\FindGroupId;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Public\Queries\FindEventId;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : convie un groupe à un événement du mariage du contexte (tâche 27b ; la route exige `events.manage`). L'événement
 * (non supprimé) et le groupe sont relus en base dans le mariage du contexte, et ce sont ces identifiants-là qui sont
 * écrits, jamais ceux du client (m84, S5). Inconnus ou d'un autre mariage : `ModelNotFoundException` (404), sans oracle
 * d'existence. Idempotent (une ligne par couple) ; sérialisée par mariage pour que deux envois simultanés n'en écrivent pas deux.
 *
 * @throws ModelNotFoundException
 */
final readonly class InviteGroupToEvent
{
    public function __construct(private SerializedPerWedding $serialized, private FindEventId $events, private FindGroupId $groups) {}

    public function __invoke(string $eventId, string $groupId): void
    {
        $eventId = ($this->events)($eventId) ?? throw (new ModelNotFoundException)->setModel(Event::class);
        $groupId = ($this->groups)($groupId) ?? throw new ModelNotFoundException;

        ($this->serialized)('event-invitations', function () use ($eventId, $groupId): void {
            if (EventGroupInvitation::query()->where('event_id', $eventId)->where('group_id', $groupId)->exists()) {
                return;
            }

            $invitation = new EventGroupInvitation;
            $invitation->event_id = $eventId;
            $invitation->group_id = $groupId;
            $invitation->save();
        });
    }
}
