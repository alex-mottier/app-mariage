<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\GroupMembershipGuard;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Models\User;
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : crée un groupe et y ajoute une sélection de personnes, en une seule opération (m127). Les règles qui ne dépendent
 * d'aucun groupe (`guests.edit`, jamais sa propre personne) sont vérifiées **avant** la création, refus journalisé hors
 * transaction : un refus ne laisse donc plus de groupe vide qui consomme le plafond et le nom. La création et l'ajout
 * partagent ensuite une transaction : si l'ajout échoue (course, personne inconnue), le groupe n'est pas créé, et un refus
 * de droits est journalisé après l'annulation. Renvoie l'identifiant du groupe.
 *
 * @throws GrantRefused
 * @throws GroupRefused
 * @throws ModelNotFoundException
 */
final readonly class CreateGroupWithPeople
{
    public function __construct(
        private CreateGroup $create,
        private AddPeopleToGroup $add,
        private GroupMembershipGuard $guard,
        private Atomically $atomically,
    ) {}

    /**
     * @param  list<string>  $personIds
     */
    public function __invoke(User $actor, string $name, array $personIds): string
    {
        $this->guard->authorizeNewGroup($actor, $personIds);

        try {
            return ($this->atomically)(function () use ($actor, $name, $personIds): string {
                $groupId = ($this->create)($actor, $name);
                ($this->add)($actor, $groupId, $personIds);

                return $groupId;
            });
        } catch (GrantRefused $refused) {
            // Le refus écrit par l'ajout a été annulé avec la transaction : on le journalise ici.
            $this->guard->record($actor, $refused);

            throw $refused;
        }
    }
}
