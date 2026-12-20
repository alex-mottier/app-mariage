<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use App\Domains\Compliance\Public\AuditAction;
use Spatie\LaravelData\Data;

/**
 * Événement du journal d'audit pour l'affichage (DTO, jamais le modèle). `meta` a déjà été nettoyé à l'écriture.
 */
final class AuditEventData extends Data
{
    /**
     * @param  array<array-key, mixed>  $meta
     */
    public function __construct(
        public readonly string $id,
        public readonly AuditAction $action,
        public readonly ?string $actorUserId,
        public readonly bool $byPlatformAdmin,
        public readonly ?string $subjectType,
        public readonly ?string $subjectId,
        public readonly array $meta,
        public readonly string $createdAt,
        public readonly string $cursor,
        public readonly string $beforeCursor,
    ) {}
}
