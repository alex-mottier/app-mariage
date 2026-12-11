<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\HouseholdChanged;
use App\Domains\Guests\Public\Exceptions\HouseholdDeletionRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdUpdateRefused;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Http\Requests\SaveHouseholdRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Écriture des foyers (tâche 24b) : créer, modifier, supprimer. Les routes exigent `guests.edit` (`can`) ; le contrôleur
 * ne fait que déléguer aux Actions, qui travaillent dans le mariage du contexte (S5). Le mariage est celui de l'URL (déjà lié et contrôlé par `wedding.context`, d'où le paramètre `Wedding` en premier : il garde les paramètres suivants dans l'ordre). Le foyer vient de l'URL en chaîne :
 * c'est l'Action qui le cherche dans le mariage (inconnu ou d'un autre mariage : 404). Après écriture, redirection vers la
 * liste avec le panneau du foyer ouvert (ou fermé après suppression).
 */
final class HouseholdController extends Controller
{
    public function store(SaveHouseholdRequest $request, Wedding $wedding, CreateHousehold $create): RedirectResponse
    {
        try {
            $id = $create($request->toInput(), $request->user() ?? abort(401));
        } catch (GuestLimitReached $limit) {
            throw $this->limitReached($limit);
        } catch (PlusOneRefused $refused) {
            throw ValidationException::withMessages(['members' => PersonController::plusOneMessage($refused)]);
        } catch (GroupRefused $refused) {
            throw ValidationException::withMessages(['members' => GroupController::nameRefusalMessage($refused)]);
        } catch (GrantRefused $refused) {
            throw ValidationException::withMessages(['members' => GroupController::refusalMessage($refused)]);
        }

        return $this->toPanel($wedding, $id);
    }

    public function update(SaveHouseholdRequest $request, Wedding $wedding, string $household, UpdateHousehold $update): RedirectResponse
    {
        try {
            $update($request->user() ?? abort(401), $household, $request->toInput());
        } catch (GuestLimitReached $limit) {
            throw $this->limitReached($limit);
        } catch (HouseholdChanged) {
            throw ValidationException::withMessages(['household' => __('guests.household_changed')]);
        } catch (HouseholdUpdateRefused) {
            throw ValidationException::withMessages(['members' => __('guests.household_linked_account_removal')]);
        } catch (PlusOneRefused $refused) {
            throw ValidationException::withMessages(['members' => PersonController::plusOneMessage($refused)]);
        } catch (GroupRefused $refused) {
            throw ValidationException::withMessages(['members' => GroupController::nameRefusalMessage($refused)]);
        } catch (GrantRefused $refused) {
            throw ValidationException::withMessages(['members' => GroupController::refusalMessage($refused)]);
        }

        return $this->toPanel($wedding, $household);
    }

    public function destroy(Request $request, Wedding $wedding, string $household, DeleteHousehold $delete): RedirectResponse
    {
        try {
            $delete($request->user() ?? abort(401), $household);
        } catch (HouseholdDeletionRefused) {
            throw ValidationException::withMessages(['household' => __('guests.household_linked_account')]);
        }

        return to_route('wedding.guests', ['wedding' => $wedding], 303);
    }

    private function toPanel(Wedding $wedding, string $householdId): RedirectResponse
    {
        return to_route('wedding.guests', ['wedding' => $wedding, 'panel' => 'household:'.$householdId], 303);
    }

    private function limitReached(GuestLimitReached $limit): ValidationException
    {
        return ValidationException::withMessages(['members' => __('guests.limit_reached', ['max' => (string) CountRemainingGuestSlots::maxPeople()])]);
    }
}
