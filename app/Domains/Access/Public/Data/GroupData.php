<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un groupe de personnes du mariage (S8 : identifiant et nom seulement, jamais un modèle ni les grants du groupe).
 */
#[TypeScript]
final class GroupData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
