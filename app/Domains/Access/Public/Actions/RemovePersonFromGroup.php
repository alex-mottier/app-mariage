<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\GroupMembershipGuard;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : retire une personne d'un groupe du mariage du contexte (S9, m35). Mêmes règles que l'ajout, portées par
 * `GroupMembershipGuard` : `guests.edit`, jamais sa propre personne, et on ne retire que d'un groupe dont on a tous les
 * grants (retirer ôte ces droits). Le retrait d'une personne qui n'est pas dans le groupe est sans effet. Journalisé
 * (`GroupMemberRemoved`, m46) ; chaque refus aussi. Personne ou groupe inconnu ou d'un autre mariage : `ModelNotFoundException`.
 *
 * @throws ModelNotFoundException
 */
final readonly class RemovePersonFromGroup
{
    public function __construct(
        private GroupMembershipGuard $guard,
        private PermissionResolver $resolver,
        private RecordAuditEvent $audit,
    ) {}

    public function __invoke(User $actor, string $groupId, string $personId): void
    {
        $group = Group::query()->findOrFail($groupId);
        $person = Person::query()->findOrFail($personId);

        $removed = $this->guard->guarded($actor, $group, [$person->id], fn (Group $locked): int => $locked->people()->detach($person->id));

        $this->resolver->forget();

        if ($removed > 0) {
            ($this->audit)(AuditAction::GroupMemberRemoved, $actor, $group, ['person_id' => $person->id]);
        }
    }
}
