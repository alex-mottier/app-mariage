<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Le sujet d'un octroi ou d'un retrait de droits (une personne **ou** un groupe du mariage du contexte, S9), résolu et
 * contrôlé pour `GrantPermission` et `RevokePermission` : jamais ses propres droits, ni sa personne, ni un groupe dont on
 * fait partie. Un sujet absent ou d'un autre mariage lève `ModelNotFoundException` (404, S5). Le groupe est relu sous
 * verrou (`lockForUpdate`) : à appeler dans la transaction de l'Action (m63).
 */
final readonly class GrantSubject
{
    public function __construct(public Model $target, public ?string $personId, public ?string $groupId) {}

    /**
     * @throws GrantRefused
     * @throws ModelNotFoundException
     */
    public static function resolve(User $actor, ?string $personId, ?string $groupId): self
    {
        $actorPersonId = Membership::query()->where('user_id', $actor->getKey())->value('person_id');
        $actorPersonId = is_string($actorPersonId) ? $actorPersonId : null;

        if ($personId !== null) {
            $person = Person::query()->findOrFail($personId);

            if ($actorPersonId !== null && $person->id === $actorPersonId) {
                throw GrantRefused::ownRights();
            }

            return new self($person, $person->id, null);
        }

        $group = Group::query()->whereKey($groupId)->lockForUpdate()->firstOrFail();

        if ($actorPersonId !== null && $group->people()->whereKey($actorPersonId)->exists()) {
            throw GrantRefused::ownRights();
        }

        return new self($group, null, $group->id);
    }

    /**
     * Le filtre ou les attributs qui désignent le sujet sur la table des grants.
     *
     * @return array<string, string>
     */
    public function column(): array
    {
        return $this->personId !== null ? ['person_id' => $this->personId] : ['group_id' => (string) $this->groupId];
    }

    /**
     * La personne qui est le dernier des mariés du mariage (S9). Jamais un groupe, même s'il la contient : le préréglage
     * `Couple` porte déjà tout le catalogue, un grant de groupe n'ajoute rien à ses droits et le retirer ne lui en ôte aucun.
     * La vraie règle « jamais le dernier marié » porte sur l'appartenance et le préréglage (tâche 55b).
     */
    public function isLastCouple(): bool
    {
        $couples = Membership::query()->where('preset', 'couple')->get(['person_id']);

        if ($couples->count() !== 1) {
            return false;
        }

        $personId = $couples->first()?->person_id;

        if ($personId === null) {
            return false;
        }

        return $this->personId === $personId;
    }
}
