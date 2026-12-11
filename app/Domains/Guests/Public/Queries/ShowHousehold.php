<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupData;
use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PlusOneLinks;
use App\Domains\Guests\Public\Data\HouseholdData;
use App\Domains\Guests\Public\Data\HouseholdMemberData;
use Illuminate\Support\Str;

/**
 * Query : la fiche d'un foyer du mariage du contexte (S5 : un identifiant d'un autre mariage ne trouve rien, comme un
 * identifiant inconnu : `null`, jamais une erreur qui trahirait son existence). DTO sans régime ni donnée de santé (S12).
 * Le panneau qui l'affiche est la tâche 24b.
 */
final readonly class ShowHousehold
{
    public function __construct(private ListGroupMemberships $groups, private PlusOneLinks $plusOnes) {}

    public function __invoke(string $householdId): ?HouseholdData
    {
        if (! Str::isUuid($householdId)) {
            return null;
        }

        $household = Household::query()->find($householdId);

        if (! $household instanceof Household) {
            return null;
        }

        $people = $household->people()->orderBy('last_name')->orderBy('first_name')->get();
        $memberships = ($this->groups)();
        $links = ($this->plusOnes)();
        $groupIds = [];

        foreach ($people as $person) {
            foreach ($memberships->groupIdsByPerson[$person->id] ?? [] as $groupId) {
                $groupIds[$groupId] = true;
            }
        }

        return new HouseholdData(
            $household->id,
            $household->name,
            $household->email,
            $household->phone,
            array_values($people->map(fn (Person $person): HouseholdMemberData => new HouseholdMemberData(
                $person->id,
                $person->first_name,
                $person->last_name,
                $person->kind,
                $person->email,
                $person->phone,
                $this->groupsOf($person->id, $memberships),
                $person->plus_one_allowed,
                $links['plusOneNameOf'][$person->id] ?? null,
                $links['bringerFirstNameOf'][$person->id] ?? null,
            ))->all()),
            array_values(array_filter($memberships->groups, fn (GroupData $group): bool => isset($groupIds[$group->id]))),
        );
    }

    /**
     * @return list<GroupData>
     */
    private function groupsOf(string $personId, GroupMembershipsData $memberships): array
    {
        $ids = array_flip($memberships->groupIdsByPerson[$personId] ?? []);

        return array_values(array_filter($memberships->groups, fn (GroupData $group): bool => isset($ids[$group->id])));
    }
}
