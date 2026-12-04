<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;

/**
 * Action : le compte épingle le mariage (tâche 18e). L'épingle est portée par **son** appartenance à ce mariage : on ne
 * touche jamais la ligne d'un autre compte, et sans appartenance il ne se passe rien (aucune appartenance n'est créée).
 * Épingler un mariage déjà épinglé garde sa place. L'écriture se fait dans le contexte du mariage, rétabli ensuite.
 *
 * Pas d'autorisation ici : l'appelant donne **son** compte (`$request->user()`), jamais un compte venu de la requête.
 */
final readonly class PinWedding
{
    public function __construct(private WeddingContext $context) {}

    public function __invoke(Wedding $wedding, User $user): void
    {
        $this->context->run($wedding, static function () use ($user): void {
            $membership = Membership::query()->where('user_id', $user->getKey())->first();

            if ($membership instanceof Membership && $membership->pinned_at === null) {
                $membership->forceFill(['pinned_at' => now()])->save();
            }
        });
    }
}
