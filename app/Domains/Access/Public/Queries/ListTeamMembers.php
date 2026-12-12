<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Data\TeamData;
use App\Domains\Access\Public\Data\TeamMemberData;

/**
 * Query : l'équipe du mariage du contexte (S5, fail-closed sans contexte : le scope de `Membership`), un DTO par appartenance,
 * les mariés d'abord (S8, voir `TeamMemberData`). Ne vérifie pas le droit : la route exige `team.manage`.
 */
final readonly class ListTeamMembers
{
    public function __invoke(): TeamData
    {
        $members = [];

        foreach (Membership::query()->with(['user', 'person'])->orderBy('created_at')->orderBy('id')->get() as $membership) {
            $members[] = new TeamMemberData(
                $membership->id,
                $membership->preset->value,
                $membership->user?->name,
                $membership->user?->email,
                $membership->person === null ? null : trim($membership->person->first_name.' '.($membership->person->last_name ?? '')),
            );
        }

        return new TeamData($members);
    }
}
