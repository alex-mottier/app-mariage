<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une ligne de la vue Foyers (S8 : liste blanche). Les noms des membres suffisent à reconnaître le foyer ; `answered` sur `total` : les personnes invitées qui ont répondu (« 2/3 »).
 */
#[TypeScript]
final class GuestHouseholdRowData extends Data
{
    /**
     * @param  list<string>  $members  prénoms et noms des membres
     * @param  list<string>  $groups  noms des groupes des membres (sans doublon)
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $members,
        public array $groups,
        public GuestResponseStatus $response,
        public int $answered,
        public int $total,
    ) {}
}
