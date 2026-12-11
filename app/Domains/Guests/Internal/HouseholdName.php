<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

/**
 * Nom du foyer d'une personne seule : son prénom et son nom, bornés à 120 caractères (colonne `households.name`).
 * Règle commune à l'ajout d'un invité seul (`CreatePerson`) et au rattachement des personnes sans foyer.
 */
final class HouseholdName
{
    public static function forPerson(string $firstName, ?string $lastName): string
    {
        return mb_substr(trim($firstName.' '.($lastName ?? '')), 0, 120);
    }
}
