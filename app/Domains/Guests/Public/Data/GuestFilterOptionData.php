<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Un choix des filtres de la liste (foyer ou groupe) : identifiant et nom. */
#[TypeScript]
final class GuestFilterOptionData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
