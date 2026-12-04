<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Person;
use App\Models\User;

/**
 * Action : accorde une permission à une personne **ou** à un groupe du mariage du contexte (S9). Deux règles, sans
 * exception (l'admin de la plateforme n'en est pas exempt) :
 *
 * - on n'accorde que ce qu'on a soi-même (préréglage, grants directs et de groupes) ;
 * - on ne modifie jamais ses propres droits : ni sa personne, ni un groupe dont on fait partie.
 *
 * La personne ou le groupe est cherché dans le mariage du contexte (un id d'un autre mariage est introuvable). Idempotent.
 * Cette Action ne décide pas qui peut ouvrir l'écran d'équipe : c'est la Policy de la route (`team.manage`, tâche 55).
 */
final readonly class GrantPermission
{
    public function __construct(private PermissionResolver $resolver) {}

    public function __invoke(User $actor, Permission $permission, ?string $personId = null, ?string $groupId = null): void
    {
        if (($personId === null) === ($groupId === null)) {
            throw new \InvalidArgumentException('Grant to exactly one subject: a person or a group.');
        }

        if (! $this->resolver->for($actor)->has($permission)) {
            throw GrantRefused::notHeld();
        }

        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');
        $actorPersonId = is_string($actorPersonId) ? $actorPersonId : null;

        if ($personId !== null) {
            $person = Person::query()->findOrFail($personId);

            if ($actorPersonId !== null && $person->getKey() === $actorPersonId) {
                throw GrantRefused::ownRights();
            }

            $subject = ['person_id' => $person->getKey()];
        } else {
            $group = Group::query()->findOrFail($groupId);

            if ($actorPersonId !== null && $group->people()->whereKey($actorPersonId)->exists()) {
                throw GrantRefused::ownRights();
            }

            $subject = ['group_id' => $group->getKey()];
        }

        if (Grant::query()->where($subject)->where('permission', $permission->value)->exists()) {
            return;
        }

        $grant = new Grant;
        $grant->forceFill([...$subject, 'permission' => $permission, 'source' => GrantSource::Manual, 'locked' => false]);
        $grant->save();

        $this->resolver->forget();
    }
}
