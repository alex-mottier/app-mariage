<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Membership;

/**
 * Query : parmi les personnes données, celles qui sont liées à un compte du mariage du contexte (`Membership.person_id`).
 * Le résolveur de droits en dépend : une personne supprimée ne reçoit plus les grants de ses groupes (m72). Borné par le
 * scope de `Membership` (S5, fail-closed sans contexte) ; ne rend que des identifiants de personnes, jamais un compte.
 */
final readonly class ListAccountLinkedPeople
{
    /**
     * @param  list<string>  $personIds
     * @return list<string>
     */
    public function __invoke(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }

        return array_values(Membership::query()->whereIn('person_id', $personIds)->pluck('person_id')->filter(fn (mixed $id): bool => is_string($id))->all());
    }
}
