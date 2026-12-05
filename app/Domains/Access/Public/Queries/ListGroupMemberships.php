<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Public\Data\GroupData;
use App\Domains\Access\Public\Data\GroupMembershipsData;

/**
 * Query : les groupes du mariage du contexte (fail-closed sans contexte, S5) et leurs membres, en lecture seule : la liste
 * des invités n'a besoin que du « qui est dans quel groupe ». Deux requêtes quel que soit le nombre de groupes ; la
 * gestion des groupes (créer, ajouter) est celle de la tâche 26, jamais ici.
 */
final readonly class ListGroupMemberships
{
    public function __invoke(): GroupMembershipsData
    {
        $groups = [];
        $byPerson = [];

        foreach (Group::query()->with('people:id')->orderBy('name')->get() as $group) {
            $groups[] = new GroupData($group->id, $group->name);

            foreach ($group->people as $person) {
                $byPerson[$person->id][] = $group->id;
            }
        }

        return new GroupMembershipsData($groups, $byPerson);
    }
}
