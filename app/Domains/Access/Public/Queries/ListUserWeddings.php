<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\MembershipIndex;
use App\Domains\Access\Public\Data\UserWeddingData;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;

/**
 * Query : les mariages où le compte a une appartenance, triés par date (sans date en dernier), puis par slug. Jamais un mariage sans appartenance, quel que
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

        $weddings = [];

        foreach ($ids as $id) {
            $wedding = Wedding::query()->where('id', $id)->first();

            if ($wedding instanceof Wedding) {
                $weddings[] = new UserWeddingData(
                    $wedding->slug,
                    $wedding->partner_one,
                    $wedding->partner_two,
                    $wedding->wedding_date?->format('Y-m-d'),
                );
            }
        }

        // Les dates sont `Y-m-d` : l'ordre des chaînes est l'ordre chronologique ; une date absente passe après.
        usort($weddings, static fn (UserWeddingData $a, UserWeddingData $b): int => [$a->date ?? '9999-12-31', $a->slug] <=> [$b->date ?? '9999-12-31', $b->slug]);

        return $weddings;
    }
}
