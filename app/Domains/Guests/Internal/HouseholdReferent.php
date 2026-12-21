<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;

/**
 * La personne d'un foyer qui saisit à l'écran « Répondre » (34b2, m387). La session invité n'identifie que le foyer, pas la
 * personne : le serveur retient le premier adulte (par identifiant, hors +1), le même que l'écran affiche en premier. Jamais
 * un identifiant venu de la requête : le consentement « pour le compte de » ne peut pas être inscrit au nom d'un autre membre.
 */
final readonly class HouseholdReferent
{
    public function of(string $householdId): ?string
    {
        $id = Person::query()
            ->where('household_id', strtolower($householdId))
            ->where('kind', PersonKind::Adult->value)
            ->whereNull('plus_one_of')
            ->orderBy('id')
            ->value('id');

        return is_string($id) ? $id : null;
    }
}
