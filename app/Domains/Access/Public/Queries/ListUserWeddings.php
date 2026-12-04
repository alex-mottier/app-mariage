<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\MembershipIndex;
use App\Domains\Access\Public\Data\UserWeddingData;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Query : les mariages où le compte a une appartenance, triés par date (sans date en dernier), puis par slug, avec les
 * épinglés et les récents **du compte** (rangs, tâche 18e). Jamais un mariage sans appartenance, quel que soit le compte
 * (administrateur de la plateforme compris, S11). Deux requêtes quel que soit le nombre de mariages : les appartenances
 * du compte, puis ses mariages par identifiants (une liste nommée, bornée).
 */
final readonly class ListUserWeddings
{
    /** Identifiants par requête (la liste nommée d'un mariage est bornée, `WeddingRootQueryBuilder`). */
    private const int CHUNK = 100;

    /**
     * @return list<UserWeddingData>
     */
    public function __invoke(User $user): array
    {
        $memberships = MembershipIndex::query()->where('user_id', $user->getKey())->get(['wedding_id', 'pinned_at', 'last_opened_at']);

        if ($memberships->isEmpty()) {
            return [];
        }

        $pinRanks = $this->ranks($memberships->whereNotNull('pinned_at')->sortBy(fn (MembershipIndex $m): string => $m->pinned_at?->format('Y-m-d H:i:s.u').$m->wedding_id));
        $recentRanks = $this->ranks($memberships->whereNotNull('last_opened_at')->sortByDesc(fn (MembershipIndex $m): string => $m->last_opened_at?->format('Y-m-d H:i:s.u').$m->wedding_id));

        $weddings = [];

        foreach ($memberships->pluck('wedding_id')->chunk(self::CHUNK) as $ids) {
            foreach (Wedding::query()->whereIn('id', $ids->values()->all())->get() as $wedding) {
                $weddings[] = new UserWeddingData(
                    $wedding->slug,
                    $wedding->partner_one,
                    $wedding->partner_two,
                    $wedding->wedding_date?->format('Y-m-d'),
                    $pinRanks[$wedding->id] ?? null,
                    $recentRanks[$wedding->id] ?? null,
                    $wedding->venue,
                );
            }
        }

        // Les dates sont `Y-m-d` : l'ordre des chaînes est l'ordre chronologique ; une date absente passe après.
        usort($weddings, static fn (UserWeddingData $a, UserWeddingData $b): int => [$a->date ?? '9999-12-31', $a->slug] <=> [$b->date ?? '9999-12-31', $b->slug]);

        return $weddings;
    }

    /**
     * @param  Collection<int, MembershipIndex>  $sorted  déjà triées
     * @return array<string, int> id du mariage => rang (1 pour la première)
     */
    private function ranks(Collection $sorted): array
    {
        $ranks = [];
        $rank = 0;

        foreach ($sorted as $membership) {
            $ranks[$membership->wedding_id] = ++$rank;
        }

        return $ranks;
    }
}
