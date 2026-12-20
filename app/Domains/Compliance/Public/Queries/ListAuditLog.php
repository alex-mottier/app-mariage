<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\AuditLogLabels;
use App\Domains\Compliance\Public\Data\AuditLogEntryData;
use App\Domains\Compliance\Public\Data\AuditLogPageData;
use App\Models\User;

/**
 * Query : le journal d'audit du mariage du contexte pour l'écran de lecture (S8, S12), du plus récent au plus ancien, avec
 * les noms résolus côté serveur (`AuditLogEntryData`). Même garde que `ListAuditEvents` (mariés seulement : un autre compte
 * reçoit un refus, jamais une liste vide). L'admin de la plateforme n'est jamais nommé (S11). Par pages de `LIMIT` lignes ;
 * le curseur de la page suivante (nul en fin de liste) permet de remonter jusqu'au premier événement (55c3).
 */
final readonly class ListAuditLog
{
    public const int LIMIT = 100;

    public function __construct(private ListAuditEvents $events, private AuditLogLabels $labels) {}

    /**
     * @throws \InvalidArgumentException si le curseur est illisible
     */
    public function __invoke(User $user, ?string $cursor = null): AuditLogPageData
    {
        // Une ligne de plus que la page : sa seule présence dit qu'il y a une suite, sans requête de comptage.
        $events = ($this->events)($user, self::LIMIT + 1, $cursor);
        $hasMore = count($events) > self::LIMIT;
        $events = array_slice($events, 0, self::LIMIT);

        $userIds = [];
        $subjects = [];

        foreach ($events as $event) {
            if ($event->actorUserId !== null && ! $event->byPlatformAdmin) {
                $userIds[$event->actorUserId] = $event->actorUserId;
            }

            if ($event->subjectType !== null && $event->subjectId !== null) {
                $subjects[$event->subjectType][$event->subjectId] = $event->subjectId;
            }

            $personId = $this->string($event->meta['person_id'] ?? null);

            if ($personId !== null) {
                $subjects['person'][$personId] = $personId;
            }
        }

        $users = $this->labels->users(array_values($userIds));
        $names = $this->labels->subjects(array_map(array_values(...), $subjects));
        $entries = [];

        foreach ($events as $event) {
            $personId = $this->string($event->meta['person_id'] ?? null);
            $count = $event->meta['households'] ?? $event->meta['members'] ?? $event->meta['responses'] ?? null;
            $allowed = $event->meta['allowed'] ?? null;

            $entries[] = new AuditLogEntryData(
                id: $event->id,
                action: $event->action,
                actorName: $event->byPlatformAdmin || $event->actorUserId === null ? null : ($users[$event->actorUserId] ?? null),
                byPlatformAdmin: $event->byPlatformAdmin,
                subjectType: $event->subjectType,
                subjectName: $event->subjectType === null || $event->subjectId === null ? null : ($names[$event->subjectType][$event->subjectId] ?? null),
                personName: $personId === null ? null : ($names['person'][$personId] ?? null),
                permission: $this->string($event->meta['permission'] ?? null),
                rule: $this->string($event->meta['rule'] ?? null),
                count: is_int($count) ? $count : null,
                allowed: is_bool($allowed) ? $allowed : null,
                createdAt: $event->createdAt,
            );
        }

        return new AuditLogPageData($entries, $hasMore ? $events[self::LIMIT - 1]->cursor : null);
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
