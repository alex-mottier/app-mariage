<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\MembershipIndex;
use App\Domains\Access\Public\Data\UserWeddingData;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;

/**
 * Query : les mariages où le compte a une appartenance, triés par slug. Jamais un mariage sans appartenance, quel que
 * soit le compte (administrateur de la plateforme compris, S11).
 */
final readonly class ListUserWeddings
{
    /**
     * @return list<UserWeddingData>
     */
    public function __invoke(User $user): array
    {
        $ids = MembershipIndex::query()->where('user_id', $user->getKey())->pluck('wedding_id');

        $slugs = [];

        foreach ($ids as $id) {
            $wedding = Wedding::query()->where('id', $id)->first();

            if ($wedding instanceof Wedding) {
                $slugs[] = $wedding->slug;
            }
        }

        sort($slugs);

        return array_map(static fn (string $slug): UserWeddingData => new UserWeddingData($slug), $slugs);
    }
}
