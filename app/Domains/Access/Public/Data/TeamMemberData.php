<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un membre de l'équipe d'un mariage, tel que l'écran « Équipe » le montre (S8 : liste blanche, DTO, jamais un modèle) :
 * l'identifiant de l'appartenance (la cible du retrait), le rôle (préréglage), l'identité du compte (nom et e-mail du `User`,
 * m161) et le nom de la personne liée. Jamais les préférences personnelles du compte (`pinned_at`, `last_opened_at`), ni le
 * hash de mot de passe, ni les droits fins. `removable` (m200) : le résultat des règles de retrait pour le compte qui regarde,
 * calculé côté serveur, sans dire laquelle s'applique ni quels droits a la cible. Réservé à `team.manage` (route).
 */
#[TypeScript]
final class TeamMemberData extends Data
{
    public function __construct(
        public string $membershipId,
        public string $role,
        public ?string $accountName,
        public ?string $accountEmail,
        public ?string $personName,
        public bool $removable,
    ) {}
}
