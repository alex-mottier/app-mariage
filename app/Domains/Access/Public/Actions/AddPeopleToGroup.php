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
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * Action : ajoute plusieurs personnes à un groupe du mariage du contexte, en une fois (sélection multiple de la liste des
 * invités). Tout ou rien : les règles de `GroupMembershipGuard` (`guests.edit`, pas d'auto-ajout, on n'accorde que ce qu'on
 * a) sont vérifiées pour toute la sélection **avant** la première écriture, hors transaction (les refus restent
 * journalisés, m45). Une personne ou un groupe inconnu, ou d'un autre mariage, lève `ModelNotFoundException` (404, S5).
 * Idempotent ; un événement d'audit par personne réellement ajoutée.
 */
final readonly class AddPeopleToGroup
{
    /** Taille maximale d'une sélection. */
    public const int MAX_PEOPLE = 500;

    public function __construct(
        private GroupMembershipGuard $guard,
        private PermissionResolver $resolver,
        private RecordAuditEvent $audit,
        private Atomically $atomically,
    ) {}

    /**
     * @param  list<string>  $personIds
     *
     * @throws ModelNotFoundException
     */
    public function __invoke(User $actor, string $groupId, array $personIds): void
    {
        // Les uuid se comparent sans la casse en base : on normalise avant de dédoublonner (A1).
        $personIds = array_values(array_unique(array_map(strtolower(...), $personIds)));

        if ($personIds === [] || count($personIds) > self::MAX_PEOPLE) {
            throw new InvalidArgumentException('Select between 1 and '.self::MAX_PEOPLE.' people.');
        }

        $requested = count($personIds);
        $group = Group::query()->findOrFail($groupId);

        // Le garde, l'écriture et l'audit travaillent sur les ids lus en base, jamais sur ceux du client (A1).
        $personIds = array_values(Person::query()->whereIn('id', $personIds)->get()->map(fn (Person $person): string => $person->id)->all());

        if (count($personIds) !== $requested) {
            throw (new ModelNotFoundException)->setModel(Person::class);
        }

        $this->guard->authorize($actor, $group, $personIds);

        ($this->atomically)(function () use ($actor, $group, $personIds): void {
            $changes = $group->people()->syncWithoutDetaching($personIds);

            foreach ($changes['attached'] as $personId) {
                ($this->audit)(AuditAction::GroupMemberAdded, $actor, $group, ['person_id' => $personId]);
            }
        });

        $this->resolver->forget();
    }
}
