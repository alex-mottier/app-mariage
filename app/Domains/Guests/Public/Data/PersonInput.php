<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\PersonKind;

/**
 * Demande d'écriture d'une personne seule : nom, type et contact. `householdId` n'est lu qu'à la création : `null` crée un
 * foyer d'une personne avec elle, un identifiant rattache la personne à ce foyer (l'Action le cherche dans le mariage du
 * contexte). Aucune donnée de santé ici (S12).
 */
final readonly class PersonInput
{
    public function __construct(
        public string $firstName,
        public ?string $lastName,
        public PersonKind $kind,
        public ?string $email,
        public ?string $phone,
        public ?string $householdId = null,
    ) {}
}
