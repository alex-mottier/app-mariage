<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La fiche d'un foyer : nom, contact, adresse postale, membres (S8 : liste blanche ; aucun régime ni donnée de santé, S12).
 */
#[TypeScript]
final class HouseholdData extends Data
{
    /**
     * @param  list<HouseholdMemberData>  $members
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $email,
        public ?string $phone,
        public ?string $address,
        public array $members,
    ) {}
}
