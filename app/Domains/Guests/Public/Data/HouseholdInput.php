<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

/**
 * Demande de création ou de modification d'un foyer : nom, contact et liste complète de ses membres. Valeurs déjà
 * validées par la FormRequest ; l'Action revérifie ce qui touche le mariage (appartenance des identifiants, plafond).
 */
final readonly class HouseholdInput
{
    /**
     * @param  list<HouseholdMemberInput>  $members
     */
    public function __construct(
        public string $name,
        public ?string $email,
        public ?string $phone,
        public array $members,
    ) {}
}
