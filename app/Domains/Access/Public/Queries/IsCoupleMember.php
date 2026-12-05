<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Models\User;

/**
 * Query : ce compte est-il un des mariés du mariage du contexte (préréglage `Couple`) ? Lecture bornée par le scope de
 * `Membership` (fail-closed sans contexte). Sert aux Policies réservées aux mariés (journal d'audit).
 */
final readonly class IsCoupleMember
{
    public function __invoke(User $user): bool
    {
        return Membership::query()
            ->where('user_id', $user->getKey())
            ->where('preset', MembershipPreset::Couple->value)
            ->exists();
    }
}
