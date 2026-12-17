<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\MemberRemovalRules;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Data\TeamData;
use App\Domains\Access\Public\Data\TeamMemberData;
use App\Models\User;

/**
 * Query : l'équipe du mariage du contexte (S5, fail-closed sans contexte : le scope de `Membership`), un DTO par appartenance,
 * les mariés d'abord (S8, voir `TeamMemberData`). Ne vérifie pas le droit : la route exige `team.manage`. `removable` (m200) : les règles de
 * `RemoveMember` (`MemberRemovalRules`) appliquées pour `$viewer`.
 */
final readonly class ListTeamMembers
{
    public function __construct(private PermissionResolver $resolver, private MemberRemovalRules $rules) {}

    public function __invoke(User $viewer): TeamData
    {
        $held = $this->resolver->for($viewer);
        $coupleCount = $this->rules->coupleCount();
        $viewerIsCouple = $this->rules->isCouple($viewer);
        $members = [];

        foreach (Membership::query()->with(['user', 'person'])->orderBy('created_at')->orderBy('id')->get() as $membership) {
            $members[] = new TeamMemberData(
                $membership->id,
                $membership->preset->value,
                $membership->user?->name,
                $membership->user?->email,
                $membership->person === null ? null : trim($membership->person->first_name.' '.($membership->person->last_name ?? '')),
                $this->rules->refusal($viewer, $held, $membership, $coupleCount, $viewerIsCouple) === null,
            );
        }

        return new TeamData($members);
    }
}
