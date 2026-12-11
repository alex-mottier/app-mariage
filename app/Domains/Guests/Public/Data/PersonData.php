<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Access\Public\Data\GroupData;
use App\Domains\Core\Public\PersonKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La fiche d'une personne (tâche 24d ; S8 : liste blanche, aucun régime ni donnée de santé, S12). Le foyer est donné par
 * son identifiant et son nom seulement : sa fiche est un autre panneau. Tout invité a un foyer (24e1).
 */
#[TypeScript]
final class PersonData extends Data
{
    /**
     * @param  list<GroupData>  $groups  groupes de la personne, par nom
     */
    public function __construct(
        public string $id,
        public string $firstName,
        public ?string $lastName,
        public PersonKind $kind,
        public ?string $email,
        public ?string $phone,
        public string $householdId,
        public string $householdName,
        public array $groups,
        public bool $plusOneAllowed,
        public ?string $plusOneName,
        public ?string $plusOneOfName,
    ) {}
}
