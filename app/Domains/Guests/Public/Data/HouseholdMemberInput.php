<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\PersonKind;

/**
 * Un membre dans une demande d'écriture de foyer. `id` est celui d'un membre existant (modification) ou `null` (nouveau).
 * `groupIds` et `plusOneAllowed` ne servent que pour un nouveau membre (24f, 32c1). Aucune donnée de santé ici (S12) : le régime a sa propre tâche et sa permission.
 */
final readonly class HouseholdMemberInput
{
    /**
     * @param  list<string>  $groupIds
     * @param  list<string>  $newGroups  noms de groupes à créer avec le membre (sans événement ni droit)
     */
    public function __construct(
        public ?string $id,
        public string $firstName,
        public ?string $lastName,
        public PersonKind $kind,
        public ?string $email,
        public ?string $phone,
        public array $groupIds = [],
        public array $newGroups = [],
        public bool $plusOneAllowed = false,
    ) {}
}
