<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\AcceptAllHouseholdSuggestions;
use App\Domains\Guests\Public\Actions\AcceptHouseholdSuggestion;
use App\Domains\Guests\Public\Actions\MovePersonToHousehold;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\HouseholdMergeRefused;
use App\Domains\Guests\Public\Exceptions\PlusOneRefused;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Propositions de foyers (tâche 57b) : fusionner une proposition ou les propositions affichées (A1 : jamais plus que ce que les mariés ont vu), déplacer une personne. Les routes exigent
 * `guests.edit` et `throttle:guests-write` ; le contrôleur ne fait que déléguer aux Actions, qui cherchent chaque foyer et la
 * personne dans le mariage du contexte (inconnu ou d'un autre mariage : 404, S5). Les identifiants sont validés comme UUID,
 * rien d'autre n'est lu de la requête. Après écriture, redirection vers la liste.
 */
final class HouseholdSuggestionController extends Controller
{
    public function accept(Request $request, Wedding $wedding, AcceptHouseholdSuggestion $accept): RedirectResponse
    {
        $data = $request->validate([
            'household_ids' => ['required', 'array', 'min:2', 'max:50'],
            'household_ids.*' => ['uuid', 'distinct:ignore_case'],
        ]);

        try {
            /** @var list<string> $ids */
            $ids = array_values($data['household_ids']);
            $accept($this->actor($request), $ids);
        } catch (HouseholdMergeRefused) {
            throw ValidationException::withMessages(['household_ids' => __('guests.merge_stale')]);
        } catch (HouseholdFull) {
            throw ValidationException::withMessages(['household_ids' => $this->full()]);
        }

        return to_route('wedding.guests', ['wedding' => $wedding], 303);
    }

    public function acceptAll(Request $request, Wedding $wedding, AcceptAllHouseholdSuggestions $acceptAll): RedirectResponse
    {
        $data = $request->validate([
            'groups' => ['present', 'array', 'max:100'],
            'groups.*' => ['array', 'min:2', 'max:50'],
            'groups.*.*' => ['uuid', 'distinct:ignore_case'],
        ]);

        /** @var list<list<string>> $groups */
        $groups = array_values(array_map(array_values(...), $data['groups']));
        $result = $acceptAll($this->actor($request), $groups);

        return to_route('wedding.guests', ['wedding' => $wedding], 303)->with('merge_all', $result);
    }

    public function move(Request $request, Wedding $wedding, string $person, MovePersonToHousehold $move): RedirectResponse
    {
        $data = $request->validate(['household_id' => ['required', 'uuid']]);

        try {
            $move($this->actor($request), $person, $data['household_id']);
        } catch (HouseholdFull) {
            throw ValidationException::withMessages(['household_id' => $this->full()]);
        } catch (PlusOneRefused $refused) {
            throw ValidationException::withMessages(['household_id' => PersonController::plusOneMessage($refused)]);
        }

        return to_route('wedding.guests', ['wedding' => $wedding, 'panel' => 'person:'.$person], 303);
    }

    private function full(): string
    {
        return __('guests.household_full', ['max' => (string) config()->integer('guests.max_household_members', 20)]);
    }

    private function actor(Request $request): User
    {
        return $request->user() instanceof User ? $request->user() : abort(401);
    }
}
