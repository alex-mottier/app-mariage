<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La liste des invités du mariage du contexte (S5, S8 : DTO, liste blanche). Une seule des deux listes est remplie, selon
 * la vue ; `total` compte les personnes du mariage (hors filtres), `withoutHousehold` celles qui n'ont pas de foyer.
 */
#[TypeScript]
final class GuestListData extends Data
{
    /**
     * @param  list<GuestPersonRowData>  $people
     * @param  list<GuestHouseholdRowData>  $households
     * @param  list<GuestFilterOptionData>  $householdOptions
     * @param  list<GuestFilterOptionData>  $groupOptions
     */
    public function __construct(
        public GuestListView $view,
        public ?string $householdFilter,
        public ?string $groupFilter,
        public array $people,
        public array $households,
        public int $total,
        public int $withoutHousehold,
        public array $householdOptions,
        public array $groupOptions,
    ) {}
}
