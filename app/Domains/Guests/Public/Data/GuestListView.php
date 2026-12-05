<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Les deux vues de la liste des invités : une ligne par personne, ou une ligne par foyer. */
#[TypeScript]
enum GuestListView: string
{
    case People = 'people';
    case Households = 'households';
}
