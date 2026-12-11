<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Guests\Internal\GroupsOnCreate;
use App\Domains\Guests\Internal\HouseholdCreation;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Models\User;

/**
 * Action : crée un foyer et ses membres dans le mariage du contexte (S5 : `wedding_id` vient du contexte, jamais de la
 * demande). `guests.edit` est vérifié ici (défense en profondeur, en plus de la route, m167) : sans lui, `GuestsEditRefused` et
 * rien n'est écrit. L'import ne passe pas par ici : il utilise le chemin interne `HouseholdCreation`. Refuse, sans rien écrire,
 * si le plafond de personnes du mariage serait dépassé (m58), sous le verrou du mariage (m60). Renvoie l'identifiant du foyer.
 *
 * Les groupes demandés pour les membres (`groupIds`, 24f) sont posés dans la même transaction par `AddPeopleToGroup` au nom
 * de `$actor` : un groupe refusé ou inconnu annule le foyer entier. Les nouveaux groupes (`newGroups`) sont créés dans la même transaction par `CreateGroup` (nom pris ou plafond atteint : `GroupRefused`, tout est annulé). Le +1 d'un membre (`plusOneAllowed`, 32c1)
 * s'accorde dans la même transaction par `SetPlusOneAllowance`.
 *
 * @throws GuestLimitReached
 * @throws GuestsEditRefused
 * @throws GrantRefused
 * @throws GroupRefused
 */
final readonly class CreateHousehold
{
    public function __construct(private HouseholdCreation $creation, private ResolvePermissions $permissions, private GroupsOnCreate $groups) {}

    public function __invoke(HouseholdInput $input, User $actor): string
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        try {
            return ($this->creation)($input, $actor);
        } catch (GrantRefused $refused) {
            $this->groups->refused($actor, $refused);

            throw $refused;
        }
    }
}
