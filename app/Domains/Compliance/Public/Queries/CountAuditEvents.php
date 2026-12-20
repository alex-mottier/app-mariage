<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\AuditCursor;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Query : le nombre d'événements du journal d'audit du mariage du contexte (55c3), pour l'indication « Page 2 sur 5 ». Avec un
 * curseur « avant », seulement les événements plus récents que celui qu'il désigne. Même garde que `ListAuditEvents` (mariés
 * seulement), et toujours borné au mariage du contexte.
 */
final readonly class CountAuditEvents
{
    /**
     * @throws \InvalidArgumentException si le curseur est illisible
     */
    public function __invoke(User $user, ?string $beforeCursor = null): int
    {
        Gate::forUser($user)->authorize('viewAny', AuditEvent::class);

        $position = $beforeCursor === null ? null : AuditCursor::decode($beforeCursor);
        $query = AuditEvent::query();

        if ($position !== null) {
            $query->where(static fn ($q) => $q
                ->where('created_at', '>', $position->createdAt)
                ->orWhere(static fn ($tie) => $tie->where('created_at', $position->createdAt)->where('id', '>', $position->id)));
        }

        return $query->count();
    }
}
