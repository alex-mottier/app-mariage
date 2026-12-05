<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\Data\AuditEventData;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Query : les derniers événements du journal d'audit du mariage du contexte, du plus récent au plus ancien. Réservée
 * aux mariés (Policy `viewAny`) : un autre compte reçoit un refus (403), jamais une liste vide.
 */
final readonly class ListAuditEvents
{
    public const int MAX = 200;

    /**
     * @return list<AuditEventData>
     */
    public function __invoke(User $user, int $limit = 50): array
    {
        Gate::forUser($user)->authorize('viewAny', AuditEvent::class);

        $events = AuditEvent::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, self::MAX)))
            ->get()
            ->map(static fn (AuditEvent $event): AuditEventData => new AuditEventData(
                id: $event->id,
                action: $event->action,
                actorUserId: $event->actor_user_id,
                byPlatformAdmin: $event->by_platform_admin,
                subjectType: $event->subject_type,
                subjectId: $event->subject_id,
                meta: $event->meta,
                createdAt: $event->created_at->toIso8601String(),
            ))
            ->all();

        return array_values($events);
    }
}
