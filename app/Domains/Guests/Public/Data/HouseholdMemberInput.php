<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\PersonKind;

/**
 * Un membre dans une demande d'écriture de foyer. `id` est celui d'un membre existant (modification) ou `null` (nouveau).
 * Aucune donnée de santé ici (S12) : le régime a sa propre tâche et sa permission.
 */
final readonly class HouseholdMemberInput
{
    public function __construct(
        public ?string $id,
        public string $firstName,
        public ?string $lastName,
        public PersonKind $kind,
        public ?string $email,
        public ?string $phone,
    ) {}
}
