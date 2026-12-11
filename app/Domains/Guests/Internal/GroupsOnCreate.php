<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Access\Public\Actions\AddPeopleToGroup;
use App\Domains\Access\Public\Actions\CreateGroup;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Ajout aux groupes des personnes qu'une Action vient de créer (24f), dans la transaction de cette Action : tout passe par
 * l'Action publique `AddPeopleToGroup` et ses contrôles (`guests.edit`, groupe du mariage seulement, groupe porteur de
 * droits : `team.manage` et on n'accorde que ce qu'on a, S9). Un groupe refusé lève, ce qui annule la création entière :
 * aucune personne orpheline. Le refus que le garde journalise lui-même l'est dans la transaction, donc perdu avec elle :
 * `refused()` le journalise à nouveau, à appeler **hors** de la transaction (m45, la règle seulement).
 */
final readonly class GroupsOnCreate
{
    public function __construct(private AddPeopleToGroup $add, private CreateGroup $create, private RecordAuditEvent $audit) {}

    /**
     * @param  array<string, list<string>>  $groupIdsByPerson  groupes demandés, par identifiant de personne créée
     * @param  array<string, list<string>>  $newGroupsByPerson  noms de groupes à créer, par identifiant de personne créée
     *
     * @throws GrantRefused
     * @throws GroupRefused
     * @throws ModelNotFoundException
     */
    public function __invoke(User $actor, array $groupIdsByPerson, array $newGroupsByPerson = []): void
    {
        $peopleByGroup = [];

        foreach ($this->createGroups($actor, $newGroupsByPerson) as $personId => $groupIds) {
            $groupIdsByPerson[$personId] = [...$groupIdsByPerson[$personId] ?? [], ...$groupIds];
        }

        foreach ($groupIdsByPerson as $personId => $groupIds) {
            foreach (array_unique(array_map(strtolower(...), $groupIds)) as $groupId) {
                $peopleByGroup[$groupId][] = (string) $personId;
            }
        }

        foreach ($peopleByGroup as $groupId => $personIds) {
            ($this->add)($actor, (string) $groupId, $personIds);
        }
    }

    /**
     * Crée chaque nom de groupe une fois (même nom saisi pour plusieurs personnes, sans tenir compte de la casse ni des
     * espaces en trop) par `CreateGroup` : mêmes droits, même validation, même unicité et même plafond que la fiche (un nom
     * déjà pris lève `GroupRefused`, comme sur la fiche). Un groupe créé ainsi n'a ni événement ni droit.
     *
     * @param  array<string, list<string>>  $newGroupsByPerson
     * @return array<string, list<string>> identifiants des groupes créés, par personne
     *
     * @throws GrantRefused
     * @throws GroupRefused
     */
    private function createGroups(User $actor, array $newGroupsByPerson): array
    {
        $created = [];
        $idsByPerson = [];

        foreach ($newGroupsByPerson as $personId => $names) {
            foreach ($names as $name) {
                $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
                $created[$key] ??= ($this->create)($actor, $name);
                $idsByPerson[$personId][] = $created[$key];
            }
        }

        return $idsByPerson;
    }

    public function refused(User $actor, GrantRefused $refused): void
    {
        ($this->audit)(AuditAction::GroupMemberRefused, $actor, meta: ['rule' => $refused->rule()]);
    }
}
