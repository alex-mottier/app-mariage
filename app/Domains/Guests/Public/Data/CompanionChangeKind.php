<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Ce qui est arrivé à l'accompagnant d'un foyer lors d'un envoi (m174). */
#[TypeScript]
enum CompanionChangeKind: string
{
    case Added = 'added';
    case Renamed = 'renamed';
    case Removed = 'removed';
}
