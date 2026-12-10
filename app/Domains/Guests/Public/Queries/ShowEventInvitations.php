<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupData;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\EventGroupInvitation;
use App\Domains\Guests\Public\Data\EventInvitationGridData;
use App\Domains\Guests\Public\Data\InvitedGroupRowData;

/**
 * Query : la grille groupes x événements du mariage du contexte (tâche 27b, S5 : fail-closed sans contexte). Les événements
 * supprimés n'y figurent pas, ni leurs invitations. Renvoie un DTO, jamais un modèle (S8).
 */
final readonly class ShowEventInvitations
{
    public function __construct(private ListEvents $events, private ListGroupMemberships $groups) {}

    public function __invoke(): EventInvitationGridData
    {
        $events = ($this->events)()->events;
        $memberships = ($this->groups)();

        $counts = [];

        foreach ($memberships->groupIdsByPerson as $groupIds) {
            foreach ($groupIds as $groupId) {
                $counts[$groupId] = ($counts[$groupId] ?? 0) + 1;
            }
        }

        $invited = [];

        if ($events !== []) {
            $eventIds = array_map(fn (EventData $event): string => $event->id, $events);

            foreach (EventGroupInvitation::query()->whereIn('event_id', $eventIds)->orderBy('id')->get() as $invitation) {
                $invited[$invitation->group_id][] = $invitation->event_id;
            }
        }

        return new EventInvitationGridData(
            $events,
            array_map(fn (GroupData $group): InvitedGroupRowData => new InvitedGroupRowData($group->id, $group->name, $counts[$group->id] ?? 0), $memberships->groups),
            $invited,
        );
    }
}
