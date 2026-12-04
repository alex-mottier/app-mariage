<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\MembershipIndex;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;

/**
 * Query : le compte a-t-il une appartenance à ce mariage ? C'est la seule source de l'ability `access-wedding` : ni
 * `is_platform_admin` ni un rôle global n'ouvrent un mariage (S11 : la console `admin.` a sa propre porte, auditée).
 */
final readonly class CanAccessWedding
{
    public function __invoke(User $user, Wedding $wedding): bool
    {
        return MembershipIndex::query()
            ->where('user_id', $user->getKey())
            ->where('wedding_id', $wedding->getKey())
            ->exists();
    }
}
