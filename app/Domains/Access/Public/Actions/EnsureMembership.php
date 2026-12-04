<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;

/**
 * Action : le compte appartient au mariage (idempotent : une appartenance existante est conservée telle quelle, son
 * préréglage n'est pas modifié). Elle écrit dans le contexte du mariage visé, puis rétablit le contexte précédent.
 *
 * **Aucune autorisation ici** (S9) : l'appelant a déjà décidé. Aujourd'hui seuls le seeder local et les tests
 * l'appellent ; la console de la plateforme (tâche 22, audit) et l'invitation de membres (tâches 19 et 20 : on n'accorde
 * que ce qu'on a) l'envelopperont avant d'ouvrir un chemin utilisateur.
 */
final readonly class EnsureMembership
{
    public function __construct(private WeddingContext $context) {}

    public function __invoke(Wedding $wedding, User $user, MembershipPreset $preset): void
    {
        $this->context->run($wedding, static function () use ($user, $preset): void {
            if (Membership::query()->where('user_id', $user->id)->exists()) {
                return;
            }

            $membership = new Membership;
            $membership->user_id = $user->id;
            $membership->preset = $preset;
            $membership->save();
        });
    }
}
