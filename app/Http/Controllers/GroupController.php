<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Actions\AddPeopleToGroup;
use App\Domains\Access\Public\Actions\CreateGroupWithPeople;
use App\Domains\Access\Public\Actions\RemovePersonFromGroup;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Core\Internal\Wedding;
use App\Http\Requests\GroupPeopleRequest;
use App\Http\Requests\NewGroupRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Groupes d'invités (tâche 26) : créer à la volée avec une sélection, ajouter une sélection à un groupe, retirer une
 * personne. Les routes exigent `guests.edit` (`can`) et la limite de débit des écritures du module (m62) ; le contrôleur
 * délègue aux Actions, qui refont les vérifications de droits (m34) et travaillent dans le mariage du contexte (S5). Il
 * n'ouvre aucune transaction (m45 : un refus écrit dans une transaction annulée serait perdu). Un refus de droits (on
 * n'accorde que ce qu'on a, pas soi-même) devient une erreur de formulaire 422 lisible : rien n'est écrit, le refus est
 * déjà journalisé par l'Action. Le groupe vient de l'URL en UUID, cherché dans le mariage par l'Action (404 sinon).
 */
final class GroupController extends Controller
{
    public function store(NewGroupRequest $request, Wedding $wedding, CreateGroupWithPeople $create): RedirectResponse
    {
        try {
            $create($this->actor($request), $request->groupName(), $request->personIds());
        } catch (GroupRefused $refused) {
            throw ValidationException::withMessages(['name' => self::nameRefusalMessage($refused)]);
        } catch (GrantRefused $refused) {
            throw $this->refusal($refused);
        }

        return $this->toList($wedding);
    }

    public function addPeople(GroupPeopleRequest $request, Wedding $wedding, string $group, AddPeopleToGroup $add): RedirectResponse
    {
        return $this->addTo($wedding, $add, $this->actor($request), $group, $request->personIds());
    }

    public function removePerson(Request $request, Wedding $wedding, string $group, string $person, RemovePersonFromGroup $remove): RedirectResponse
    {
        try {
            $remove($this->actor($request), $group, $person);
        } catch (GrantRefused $refused) {
            throw $this->refusal($refused);
        }

        return $this->toList($wedding);
    }

    /**
     * @param  list<string>  $personIds
     */
    private function addTo(Wedding $wedding, AddPeopleToGroup $add, User $actor, string $groupId, array $personIds): RedirectResponse
    {
        try {
            $add($actor, $groupId, $personIds);
        } catch (GrantRefused $refused) {
            throw $this->refusal($refused);
        }

        return $this->toList($wedding);
    }

    private function toList(Wedding $wedding): RedirectResponse
    {
        // Retour à la page d'où vient la demande : les filtres et le panneau ouverts de la liste sont conservés.
        return redirect()->back(303, fallback: route('wedding.guests', ['wedding' => $wedding]));
    }

    private function actor(Request $request): User
    {
        return $request->user() instanceof User ? $request->user() : abort(401);
    }

    private function refusal(GrantRefused $refused): ValidationException
    {
        return ValidationException::withMessages(['group' => self::refusalMessage($refused)]);
    }

    /** Message d'un nom de groupe refusé (déjà pris, ou plafond de groupes atteint), partagé avec la création (24f). */
    public static function nameRefusalMessage(GroupRefused $refused): string
    {
        return $refused->isNameTaken() ? __('guests.group.name_taken') : __('guests.group.limit_reached', ['max' => (string) config()->integer('guests.max_groups', 50)]);
    }

    /** Message d'un refus de groupe, partagé avec les écrans qui posent des groupes à la création (24f). */
    public static function refusalMessage(GrantRefused $refused): string
    {
        return match ($refused->rule()) {
            'own_rights' => __('guests.group.own_rights'),
            'not_held' => __('guests.group.not_held'),
            default => __('guests.group.not_allowed'),
        };
    }
}
