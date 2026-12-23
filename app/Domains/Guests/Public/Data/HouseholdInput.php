<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Demande de création ou de modification d'un foyer : nom, contact, adresse postale facultative et liste complète de ses membres. Valeurs déjà
 * validées par la FormRequest ; l'Action revérifie ce qui touche le mariage (appartenance des identifiants, plafond).
 */
final readonly class HouseholdInput
{
    /**
     * @param  list<HouseholdMemberInput>  $members
     * @param  list<string>|null  $seenIds  Identifiants des membres que le formulaire affichait (m160). Seuls ceux-là peuvent
     *                                      être retirés ; `null` (non fourni) = aucun retrait possible.
     */
    public function __construct(
        public string $name,
        public ?string $email,
        public ?string $phone,
        public array $members,
        public ?array $seenIds = null,
        public ?string $address = null,
    ) {}
}
