<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupData;
use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PlusOneLinks;
use App\Domains\Guests\Public\Data\PersonData;
use Illuminate\Support\Str;

/**
 * Query : la fiche d'une personne du mariage du contexte (S5 : un identifiant d'un autre mariage, supprimé, inconnu ou mal
 * formé rend `null`, jamais une erreur qui trahirait son existence). DTO sans régime ni donnée de santé (S12). Le panneau qui
 * l'affiche est la tâche 24d.
 */
final readonly class ShowPerson
{
    public function __construct(private ListGroupMemberships $groups, private PlusOneLinks $plusOnes) {}

    public function __invoke(string $personId, ?GroupMembershipsData $memberships = null): ?PersonData
    {
        $personId = strtolower($personId);

        if (! Str::isUuid($personId)) {
            return null;
        }

        $person = Person::query()->with('household:id,name')->find($personId);

        if (! $person instanceof Person) {
            return null;
        }

        $memberships ??= ($this->groups)();
        $ids = array_flip($memberships->groupIdsByPerson[$person->id] ?? []);
        $links = ($this->plusOnes)();

        return new PersonData(
            $person->id,
            $person->first_name,
            $person->last_name,
            $person->kind,
            $person->email,
            $person->phone,
            $person->household_id,
            $person->household->name ?? '',
            array_values(array_filter($memberships->groups, fn (GroupData $group): bool => isset($ids[$group->id]))),
            $person->plus_one_allowed,
            $links['plusOneNameOf'][$person->id] ?? null,
            $links['bringerFirstNameOf'][$person->id] ?? null,
        );
    }
}
