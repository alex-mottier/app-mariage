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
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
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
 * Il faut `team.manage` (vérifié ici, défense en profondeur, m34 : l'API mobile réutilisera l'Action) ; la Policy de la
 * route d'équipe (tâche 55) décide en plus qui ouvre l'écran.
 *
 * Journal d'audit (S12, tâche 21) : l'octroi est journalisé (qui, quelle permission, quel sujet), et chaque refus aussi
 * (qui, quelle règle, quelle permission demandée), sans aucune donnée de la cible dans `meta`.
 */
final readonly class GrantPermission
{
    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit) {}

    public function __invoke(User $actor, Permission $permission, ?string $personId = null, ?string $groupId = null): void
    {
        if (($personId === null) === ($groupId === null)) {
            throw new \InvalidArgumentException('Grant to exactly one subject: a person or a group.');
        }

        if (! $this->resolver->for($actor)->has(Permission::TeamManage)) {
            $this->refuse($actor, $permission, 'not_allowed');

            throw GrantRefused::notAllowed();
        }

        if (! $this->resolver->for($actor)->has($permission)) {
            $this->refuse($actor, $permission, 'not_held');

            throw GrantRefused::notHeld();
        }

        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');
        $actorPersonId = is_string($actorPersonId) ? $actorPersonId : null;

        if ($personId !== null) {
            $person = Person::query()->findOrFail($personId);

            if ($actorPersonId !== null && $person->getKey() === $actorPersonId) {
                $this->refuse($actor, $permission, 'own_rights');

                throw GrantRefused::ownRights();
            }

            $subject = ['person_id' => $person->getKey()];
            $target = $person;
        } else {
            $group = Group::query()->findOrFail($groupId);

            if ($actorPersonId !== null && $group->people()->whereKey($actorPersonId)->exists()) {
                $this->refuse($actor, $permission, 'own_rights');

                throw GrantRefused::ownRights();
            }

            $subject = ['group_id' => $group->getKey()];
            $target = $group;
        }

        if (Grant::query()->where($subject)->where('permission', $permission->value)->exists()) {
            return;
        }

        $grant = new Grant;
        $grant->forceFill([...$subject, 'permission' => $permission, 'source' => GrantSource::Manual, 'locked' => false]);
        $grant->save();

        $this->resolver->forget();

        ($this->audit)(AuditAction::GrantAdded, $actor, $target, ['permission' => $permission, 'source' => GrantSource::Manual]);
    }

    /** Un refus est journalisé avant d'être levé : l'acteur et la règle, jamais la cible (m37). */
    private function refuse(User $actor, Permission $permission, string $rule): void
    {
        ($this->audit)(AuditAction::GrantRefused, $actor, meta: ['rule' => $rule, 'permission' => $permission]);
    }
}
