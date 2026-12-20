<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\AuditCursor;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\Data\AuditEventData;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Query : les derniers événements du journal d'audit du mariage du contexte, du plus récent au plus ancien. Réservée
 * aux mariés (Policy `viewAny`) : un autre compte reçoit un refus (403), jamais une liste vide. Avec un curseur (55c3), la page
 * qui suit l'événement qu'il désigne (curseur « après ») ou qui le précède (curseur « avant », pour la page précédente), dans l'ordre
 * stable date puis identifiant (sans doublon ni trou). Le résultat est toujours du plus récent au plus ancien.
 */
final readonly class ListAuditEvents
{
    public const int MAX = 200;

    /**
     * @return list<AuditEventData>
     *
     * @throws \InvalidArgumentException si le curseur est illisible
     */
    public function __invoke(User $user, int $limit = 50, ?string $cursor = null): array
    {
        Gate::forUser($user)->authorize('viewAny', AuditEvent::class);

        $position = $cursor === null ? null : AuditCursor::decode($cursor);

        $query = AuditEvent::query();

        if ($position !== null) {
            $query->where(static fn ($q) => $q
                ->where('created_at', $position->before ? '>' : '<', $position->createdAt)
                ->orWhere(static fn ($tie) => $tie->where('created_at', $position->createdAt)->where('id', $position->before ? '>' : '<', $position->id)));
        }

        $descending = $position === null || ! $position->before;

        $events = $query
            ->orderBy('created_at', $descending ? 'desc' : 'asc')
            ->orderBy('id', $descending ? 'desc' : 'asc')
            ->limit(max(1, min($limit, self::MAX)))
            ->get()
            ->when(! $descending, static fn ($rows) => $rows->reverse())
            ->map(static fn (AuditEvent $event): AuditEventData => new AuditEventData(
                id: $event->id,
                action: $event->action,
                actorUserId: $event->actor_user_id,
                byPlatformAdmin: $event->by_platform_admin,
                subjectType: $event->subject_type,
                subjectId: $event->subject_id,
                meta: $event->meta,
                createdAt: $event->created_at->toIso8601String(),
                cursor: AuditCursor::of($event),
                beforeCursor: AuditCursor::of($event, before: true),
            ))
            ->all();

        return array_values($events);
    }
}
