<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\Data\PermissionSet;
use App\Domains\Access\Public\Permission;
use App\Models\User;
use App\Support\Tenancy\WeddingRequestMemo;

/**
 * Calcule les permissions effectives d'un compte dans le mariage du contexte (S9) : préréglage de l'appartenance (en
 * code), puis grants de sa personne, puis grants des groupes de cette personne. Les grants ne font qu'**ajouter**.
 *
 * - Pas d'appartenance : ensemble vide (refus par défaut). `is_platform_admin` n'y change rien.
 * - Une valeur de `grants.permission` hors catalogue (permission retirée du code) est ignorée, jamais accordée.
 * - Le résultat est gardé par (mariage, compte) le temps de la requête dans `WeddingRequestMemo` (`scoped` : réinitialisé
 *   par Octane à chaque requête et job, aucun état statique). Une Action qui écrit des grants ou une appartenance appelle
 *   `forget()` pour la suite de la requête.
 */
final readonly class PermissionResolver
{
    public function __construct(private WeddingRequestMemo $memo) {}

    public function for(User $user): PermissionSet
    {
        return $this->memo->remember('permissions|'.(string) $user->id, fn (): PermissionSet => $this->compute($user));
    }

    public function forget(): void
    {
        $this->memo->forget();
    }

    private function compute(User $user): PermissionSet
    {
        $membership = Membership::query()->where('user_id', $user->getKey())->first();

        if ($membership === null) {
            return new PermissionSet;
        }

        $permissions = $membership->preset->permissions();

        if ($membership->person_id === null) {
            return new PermissionSet($permissions);
        }

        $groupIds = Group::query()
            ->whereHas('people', static fn ($people) => $people->whereKey($membership->person_id))
            ->pluck('id')
            ->all();

        $grants = Grant::query()
            ->where(static function ($query) use ($membership, $groupIds): void {
                $query->where('person_id', $membership->person_id);

                if ($groupIds !== []) {
                    $query->orWhereIn('group_id', $groupIds);
                }
            })
            ->get();

        foreach ($grants as $grant) {
            $granted = Permission::tryFrom($grant->permissionValue());

            if ($granted !== null) {
                $permissions[] = $granted;
            }
        }

        return new PermissionSet($permissions);
    }
}
