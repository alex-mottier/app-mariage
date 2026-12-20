<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use Spatie\LaravelData\Data;

/**
 * Une page du journal d'audit (55c3) : les lignes et le curseur de la page suivante (nul en fin de liste). Le curseur est
 * opaque : une position dans l'ordre date puis identifiant, jamais un identifiant à interpréter côté client.
 */
final class AuditLogPageData extends Data
{
    /**
     * @param  list<AuditLogEntryData>  $entries
     */
    public function __construct(
        public readonly array $entries,
        public readonly ?string $nextCursor,
    ) {}
}
