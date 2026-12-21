<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Guests\Internal\PersonHealth;

/**
 * Query (34b1) : la personne a-t-elle des allergies enregistrées ? Un booléen seulement : la valeur ne sort jamais d'ici
 * (sa lecture vient avec les écrans, 34b2 et 34c). Une personne d'un autre mariage répond non (scope du mariage).
 */
final readonly class HasRecordedAllergies
{
    public function __invoke(string $personId): bool
    {
        return PersonHealth::query()->where('person_id', $personId)->whereNotNull('allergies')->exists();
    }
}
