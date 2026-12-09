<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que la page d'import affiche : les limites annoncées avant l'envoi, la place restante du mariage (m58) et l'import en
 * cours (`null` : on est à l'étape de l'envoi).
 */
#[TypeScript]
final class GuestImportPageData extends Data
{
    public function __construct(
        public int $maxBytes,
        public int $maxRows,
        public int $remainingSlots,
        public ?GuestImportData $current,
    ) {}
}
