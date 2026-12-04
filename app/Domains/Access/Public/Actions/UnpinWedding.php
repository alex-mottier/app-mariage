<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;

/**
 * Action : le compte désépingle le mariage (tâche 18e). Même garanties que `PinWedding` : seule la ligne de ce compte
 * dans ce mariage est écrite.
 */
final readonly class UnpinWedding
{
    public function __construct(private WeddingContext $context) {}

    public function __invoke(Wedding $wedding, User $user): void
    {
        $this->context->run($wedding, static function () use ($user): void {
            $membership = Membership::query()->where('user_id', $user->getKey())->first();

            if ($membership instanceof Membership && $membership->pinned_at !== null) {
                $membership->forceFill(['pinned_at' => null])->save();
            }
        });
    }
}
