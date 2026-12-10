<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Group;

/**
 * Query : pour les personnes données, les groupes du mariage du contexte auxquels elles appartiennent (S5, fail-closed sans
 * contexte). Deux requêtes quel que soit le nombre de personnes ; une personne sans groupe est absente du résultat.
 */
final readonly class ListGroupsOfPeople
{
    /**
     * @param  list<string>  $personIds
     * @return array<string, list<string>> identifiant de personne => identifiants de groupes
     */
    public function __invoke(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }

        $members = fn ($people) => $people->whereIn('people.id', $personIds);
        $byPerson = [];

        foreach (Group::query()->whereHas('people', $members)->with(['people' => $members])->get() as $group) {
            foreach ($group->people as $person) {
                $byPerson[$person->id][] = $group->id;
            }
        }

        return $byPerson;
    }
}
