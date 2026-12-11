<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\PersonKind;

/**
 * Demande d'écriture d'une personne seule : nom, type et contact. `householdId` n'est lu qu'à la création : `null` crée un
 * foyer d'une personne avec elle, un identifiant rattache la personne à ce foyer (l'Action le cherche dans le mariage du
 * contexte). `groupIds` (création seulement) : groupes où ajouter la personne
 * avec sa création (24f). `plusOneAllowed` : accorde ou retire un +1 dans la même transaction (32c1, 32c2) ; `null` = ne pas toucher (modification). Aucune donnée de santé ici (S12).
 */
final readonly class PersonInput
{
    /**
     * @param  list<string>  $groupIds
     * @param  list<string>  $newGroups  noms de groupes à créer avec la personne (sans événement ni droit)
     */
    public function __construct(
        public string $firstName,
        public ?string $lastName,
        public PersonKind $kind,
        public ?string $email,
        public ?string $phone,
        public ?string $householdId = null,
        public array $groupIds = [],
        public array $newGroups = [],
        public ?bool $plusOneAllowed = null,
    ) {}
}
