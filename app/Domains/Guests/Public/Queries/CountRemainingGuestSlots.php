<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Core\Internal\Person;

/**
 * Query : combien de personnes le mariage du contexte peut encore accueillir (plafond `config('guests.max_people')`
 * moins les personnes non supprimées). Sert à la création d'un foyer (tâche 24b) et à l'import (tâche 25). Jamais négatif.
 */
final readonly class CountRemainingGuestSlots
{
    /** Nom du verrou par mariage qui sérialise le contrôle du plafond puis l'écriture (m60, `SerializedPerWedding`). */
    public const string LOCK = 'guests';

    public function __invoke(): int
    {
        return max(0, self::maxPeople() - Person::query()->count());
    }

    public static function maxPeople(): int
    {
        $max = config('guests.max_people');

        return is_int($max) ? $max : 2000;
    }
}
