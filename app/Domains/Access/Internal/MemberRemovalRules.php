<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\Data\PermissionSet;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Models\User;

/**
 * Les règles de retrait d'un membre (S9), en un seul endroit : `RemoveMember` les applique (et refuse), `ListTeamMembers` s'en
 * sert pour dire à l'écran quelles lignes sont retirables (m200) sans exposer les droits de la cible. Dans l'ordre :
 * on ne retire jamais sa propre appartenance (`own_rights`), jamais le dernier marié (`last_couple`), un marié seulement si
 * l'acteur en est un lui-même (`couple_only`, quels que soient ses droits : un co-organisateur aux droits complets ne retire pas
 * un marié), et seulement quelqu'un dont tous les droits sont aussi les siens (`not_held`). Le droit `team.manage` de l'acteur est vérifié par l'appelant.
 */
final readonly class MemberRemovalRules
{
    public function __construct(private PermissionResolver $resolver) {}

    /** Le nombre d'appartenances « Mariés » du mariage du contexte. */
    public function coupleCount(): int
    {
        return Membership::query()->where('preset', MembershipPreset::Couple->value)->count();
    }

    /** Le refus qui s'applique, ou `null` si `$actor` (aux droits `$held`) peut retirer `$membership`. */
    public function refusal(User $actor, PermissionSet $held, Membership $membership, int $coupleCount, bool $actorIsCouple): ?GrantRefused
    {
        if ($membership->user_id === $actor->id) {
            return GrantRefused::ownRights();
        }

        if ($membership->preset === MembershipPreset::Couple && $coupleCount === 1) {
            return GrantRefused::lastCouple();
        }

        if ($membership->preset === MembershipPreset::Couple && ! $actorIsCouple) {
            return GrantRefused::coupleOnly();
        }

        $target = $membership->user;

        if ($target !== null) {
            foreach ($this->resolver->for($target)->all() as $permission) {
                if (! $held->has($permission)) {
                    return GrantRefused::notHeld();
                }
            }
        }

        return null;
    }

    /** Si `$actor` est marié dans le mariage du contexte (et non dans un autre : la requête suit le mariage courant). */
    public function isCouple(User $actor): bool
    {
        return Membership::query()->where('user_id', $actor->id)->where('preset', MembershipPreset::Couple->value)->exists();
    }
}
