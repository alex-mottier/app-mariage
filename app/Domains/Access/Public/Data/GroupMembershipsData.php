<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;

/**
 * Les groupes du mariage et, pour chaque personne, les groupes dont elle fait partie (lecture seule). Données de
 * composition entre domaines : pas de prop Inertia directe, le domaine qui l'appelle en tire ses propres DTO.
 */
final class GroupMembershipsData extends Data
{
    /**
     * @param  list<GroupData>  $groups  triés par nom
     * @param  array<string, list<string>>  $groupIdsByPerson  identifiant de personne => identifiants de groupes
     */
    public function __construct(
        public array $groups,
        public array $groupIdsByPerson,
    ) {}

    /**
     * @return list<string> les identifiants des personnes du groupe
     */
    public function peopleOf(string $groupId): array
    {
        $people = [];

        foreach ($this->groupIdsByPerson as $personId => $groupIds) {
            if (in_array($groupId, $groupIds, true)) {
                $people[] = $personId;
            }
        }

        return $people;
    }
}
