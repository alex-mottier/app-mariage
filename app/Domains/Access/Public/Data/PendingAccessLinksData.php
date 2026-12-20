<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Les derniers liens d'accès en attente du mariage (bornés, voir `ListPendingAccessLinks`) et leur nombre total. */
#[TypeScript]
final class PendingAccessLinksData extends Data
{
    /**
     * @param  list<PendingAccessLinkData>  $links
     */
    public function __construct(
        public array $links,
        public int $total,
    ) {}
}
