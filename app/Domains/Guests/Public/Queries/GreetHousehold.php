<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Data\HouseholdGreetingData;
use Illuminate\Support\Str;

/**
 * Query : les prénoms d'un foyer du mariage du contexte, pour l'accueil de son propre site (tâche 31c). L'appelant donne
 * le foyer de la session, jamais un identifiant venu de la requête. Foyer inconnu, supprimé, d'un autre mariage ou sans
 * personne : `null` (S5), l'accueil reste anonyme.
 */
final readonly class GreetHousehold
{
    public function __invoke(string $householdId): ?HouseholdGreetingData
    {
        if (! Str::isUuid($householdId)) {
            return null;
        }

        $household = Household::query()->find($householdId);

        if (! $household instanceof Household) {
            return null;
        }

        $people = $household->people()->orderBy('id')->get();
        $adults = $people->filter(fn (Person $person): bool => $person->kind === PersonKind::Adult);
        $children = $people->filter(fn (Person $person): bool => $person->kind !== PersonKind::Adult);
        $names = [];

        foreach ($adults->concat($children) as $person) {
            $name = trim($person->first_name);

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names === [] ? null : new HouseholdGreetingData($names);
    }
}
