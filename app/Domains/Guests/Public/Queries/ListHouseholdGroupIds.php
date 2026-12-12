<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Queries\ListGroupsOfPeople;
use App\Domains\Core\Internal\Person;
use Illuminate\Support\Str;

/**
 * Query : les groupes du mariage du contexte auxquels appartient au moins une personne du foyer (tâche 38a ; sert au filtre
 * d'audience du site du mariage, S8). Tout est lu dans le mariage du contexte (S5) : un foyer inconnu, mal formé ou d'un
 * autre mariage n'a aucune personne visible, donc aucun groupe.
 */
final readonly class ListHouseholdGroupIds
{
    public function __construct(private ListGroupsOfPeople $groups) {}

    /** @return list<string> */
    public function __invoke(string $householdId): array
    {
        $householdId = strtolower($householdId);

        if (! Str::isUuid($householdId)) {
            return [];
        }

        /** @var list<string> $personIds */
        $personIds = Person::query()->where('household_id', $householdId)->pluck('id')->all();

        return array_values(array_unique(array_merge([], ...array_values(($this->groups)($personIds)))));
    }
}
