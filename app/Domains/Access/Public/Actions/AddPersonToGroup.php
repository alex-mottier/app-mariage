<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Person;
use App\Models\User;

/**
 * Action : ajoute une personne à un groupe du mariage du contexte (S9). Un groupe peut porter des grants : l'ajout
 * accorde donc ces droits, et suit la même règle que `GrantPermission` :
 *
 * - le groupe ne porte que des permissions que l'acteur a lui-même ;
 * - l'acteur ne s'ajoute jamais lui-même (sa personne), même à un groupe sans grant.
 *
 * Personne et groupe sont cherchés dans le mariage du contexte. Idempotent.
 */
final readonly class AddPersonToGroup
{
    public function __construct(private PermissionResolver $resolver) {}

    public function __invoke(User $actor, string $groupId, string $personId): void
    {
        $group = Group::query()->findOrFail($groupId);
        $person = Person::query()->findOrFail($personId);

        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');

        if (is_string($actorPersonId) && $actorPersonId === $person->getKey()) {
            throw GrantRefused::ownRights();
        }

        $held = $this->resolver->for($actor);

        foreach (Grant::query()->where('group_id', $group->getKey())->get() as $grant) {
            // Une permission hors catalogue n'est jamais accordée (résolveur) : elle ne bloque pas l'ajout.
            $carried = Permission::tryFrom($grant->permissionValue());

            if ($carried !== null && ! $held->has($carried)) {
                throw GrantRefused::notHeld();
            }
        }

        $group->people()->syncWithoutDetaching([$person->getKey()]);

        $this->resolver->forget();
    }
}
