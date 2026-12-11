<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\UpdatePerson;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Http\Requests\SavePersonRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Écriture d'une personne seule (tâche 24d) : ajouter un invité (avec son foyer créé tout seul, ou rattaché à un foyer
 * existant) et modifier sa fiche. Les routes exigent `guests.edit` (`can`) et la limite de débit du module ; le contrôleur
 * délègue aux Actions, qui revérifient le droit et travaillent dans le mariage du contexte (S5). La personne vient de l'URL en
 * chaîne : c'est l'Action qui la cherche dans le mariage (inconnue ou d'un autre mariage : 404). Après écriture, retour à la
 * liste avec la fiche de la personne ouverte.
 */
final class PersonController extends Controller
{
    public function store(SavePersonRequest $request, Wedding $wedding, CreatePerson $create): RedirectResponse
    {
        try {
            $id = $create($this->actor($request), $request->toInput());
        } catch (GuestLimitReached $limit) {
            throw ValidationException::withMessages(['first_name' => __('guests.limit_reached', ['max' => (string) CountRemainingGuestSlots::maxPeople()])]);
        } catch (HouseholdFull) {
            throw ValidationException::withMessages(['household_id' => __('guests.household_full', ['max' => (string) config()->integer('guests.max_household_members', 20)])]);
        } catch (PlusOneRefused $refused) {
            throw ValidationException::withMessages(['plus_one_allowed' => self::plusOneMessage($refused)]);
        } catch (GroupRefused $refused) {
            throw ValidationException::withMessages(['new_groups' => GroupController::nameRefusalMessage($refused)]);
        } catch (GrantRefused $refused) {
            // Un refus de groupe (S9) est une erreur du champ ; le refus de `guests.edit` est un `GuestsEditRefused` (403), distinct (m166).
            throw ValidationException::withMessages(['group_ids' => GroupController::refusalMessage($refused)]);
        }

        return $this->toPanel($wedding, $id);
    }

    public function update(SavePersonRequest $request, Wedding $wedding, string $person, UpdatePerson $update): RedirectResponse
    {
        try {
            $update($this->actor($request), $person, $request->toInput());
        } catch (PlusOneRefused $refused) {
            throw ValidationException::withMessages(['plus_one_allowed' => self::plusOneMessage($refused)]);
        }

        return $this->toPanel($wedding, $person);
    }

    /** Texte français d'un refus de +1 (une raison par message ; la raison vient de l'exception, jamais du client). */
    public static function plusOneMessage(PlusOneRefused $refused): string
    {
        return __('guests.plus_one_'.$refused->reason());
    }

    private function toPanel(Wedding $wedding, string $personId): RedirectResponse
    {
        return to_route('wedding.guests', ['wedding' => $wedding, 'panel' => 'person:'.$personId], 303);
    }

    private function actor(SavePersonRequest $request): User
    {
        return $request->user() instanceof User ? $request->user() : abort(401);
    }
}
