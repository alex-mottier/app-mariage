<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une proposition de fusion (57b) : des foyers du mariage qui partagent la même adresse. `keepId` est le foyer gardé (le plus
 * ancien) ; `mixedFamilyNames` vrai si les noms des foyers diffèrent (casse, accents, espaces ignorés : « accepter tout » les saute, S1) ; `people` le total de personnes après fusion ; `fits` faux si ce total dépasse la taille maximale d'un foyer.
 */
#[TypeScript]
final class HouseholdSuggestionData extends Data
{
    /**
     * @param  list<HouseholdSuggestionMemberData>  $households
     */
    public function __construct(
        public string $keepId,
        public string $address,
        public array $households,
        public int $people,
        public bool $fits,
        public bool $mixedFamilyNames = false,
    ) {}
}
