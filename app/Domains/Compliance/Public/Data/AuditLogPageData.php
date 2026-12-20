<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use Spatie\LaravelData\Data;

/**
 * Une page du journal d'audit (55c3) : les lignes, les curseurs des pages voisines (nuls aux bords) et la position
 * (page `page` sur `pageCount`). Les curseurs sont opaques : une position dans l'ordre date puis identifiant, jamais un
 * identifiant à interpréter côté client.
 */
final class AuditLogPageData extends Data
{
    /**
     * @param  list<AuditLogEntryData>  $entries
     */
    public function __construct(
        public readonly array $entries,
        public readonly ?string $previousCursor,
        public readonly ?string $nextCursor,
        public readonly int $page,
        public readonly int $pageCount,
    ) {}
}
