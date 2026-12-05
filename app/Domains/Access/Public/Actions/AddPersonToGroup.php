<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;

/**
 * Action : ajoute une personne à un groupe du mariage du contexte (S9). Un groupe peut porter des grants : l'ajout
 * accorde donc ces droits, et suit la même règle que `GrantPermission` :
 *
 * - le groupe ne porte que des permissions que l'acteur a lui-même ;
 * - l'acteur ne s'ajoute jamais lui-même (sa personne), même à un groupe sans grant.
 *
 * Personne et groupe sont cherchés dans le mariage du contexte. Idempotent. Journal d'audit (tâche 21) : l'ajout et chaque
 * refus sont journalisés, le groupe pour sujet ; la personne ajoutée figure dans `meta` au succès seulement, jamais dans un refus.
 */
final readonly class AddPersonToGroup
{
    public function __construct(private PermissionResolver $resolver, private RecordAuditEvent $audit) {}

    public function __invoke(User $actor, string $groupId, string $personId): void
    {
        $group = Group::query()->findOrFail($groupId);
        $person = Person::query()->findOrFail($personId);

        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');

        if (is_string($actorPersonId) && $actorPersonId === $person->getKey()) {
            $this->refuse($actor, 'own_rights');

            throw GrantRefused::ownRights();
        }

        $held = $this->resolver->for($actor);

        foreach (Grant::query()->where('group_id', $group->getKey())->get() as $grant) {
            // Une permission hors catalogue n'est jamais accordée (résolveur) : elle ne bloque pas l'ajout.
            $carried = Permission::tryFrom($grant->permissionValue());

            if ($carried !== null && ! $held->has($carried)) {
                $this->refuse($actor, 'not_held');

                throw GrantRefused::notHeld();
            }
        }

        $changes = $group->people()->syncWithoutDetaching([$person->getKey()]);

        $this->resolver->forget();

        if ($changes['attached'] !== []) {
            ($this->audit)(AuditAction::GroupMemberAdded, $actor, $group, ['person_id' => $person->getKey()]);
        }
    }

    /** Un refus est journalisé avant d'être levé : l'acteur et la règle, jamais la personne visée (m37). */
    private function refuse(User $actor, string $rule): void
    {
        ($this->audit)(AuditAction::GroupMemberRefused, $actor, meta: ['rule' => $rule]);
    }
}
