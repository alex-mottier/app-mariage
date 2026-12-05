<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Access\Public\Data\GroupData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La fiche d'un foyer : nom, contact, membres (S8 : liste blanche ; aucun régime ni donnée de santé, S12).
 */
#[TypeScript]
final class HouseholdData extends Data
{
    /**
     * @param  list<HouseholdMemberData>  $members
     * @param  list<GroupData>  $groups  groupes des membres (sans doublon)
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $email,
        public ?string $phone,
        public array $members,
        public array $groups,
    ) {}
}
