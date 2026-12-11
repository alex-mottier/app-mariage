<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\ClearPersonEventException;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Exceptions\RedundantEventException;
use App\Http\Requests\PersonEventExceptionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Exceptions par personne dans le panneau d'un foyer (tâche 27c) : inviter une personne à un événement malgré son groupe, ne
 * pas l'y inviter, ou revenir à son groupe. Les routes exigent `events.manage` (`can`) et sont limitées en débit ; le
 * contrôleur délègue aux Actions de la tâche 27b, qui relisent l'événement et la personne dans le mariage du contexte (inconnu
 * ou d'un autre mariage : 404, jamais 403, S5). Après écriture, retour au panneau du foyer.
 */
final class PersonEventExceptionController extends Controller
{
    public function set(PersonEventExceptionRequest $request, Wedding $wedding, string $event, string $person, SetPersonEventException $set): RedirectResponse
    {
        try {
            $set($event, $person, $request->invited());
        } catch (RedundantEventException) {
            throw ValidationException::withMessages(['invited' => __('events.exception_redundant')]);
        }

        return $request->fromPersonPanel() ? $this->toPersonPanel($wedding, $person) : $this->toPanel($wedding, $request->household());
    }

    public function clear(Request $request, Wedding $wedding, string $event, string $person, ClearPersonEventException $clear): RedirectResponse
    {
        $data = $request->validate(['household' => ['nullable', 'uuid'], 'person_panel' => ['nullable', 'boolean']]);
        $household = $data['household'] ?? null;

        $clear($event, $person);

        if ($request->boolean('person_panel')) {
            return $this->toPersonPanel($wedding, $person);
        }

        return $this->toPanel($wedding, is_string($household) ? strtolower($household) : null);
    }

    private function toPersonPanel(Wedding $wedding, string $personId): RedirectResponse
    {
        return to_route('wedding.guests', ['wedding' => $wedding, 'panel' => 'person:'.strtolower($personId)], 303);
    }

    private function toPanel(Wedding $wedding, ?string $householdId): RedirectResponse
    {
        return to_route('wedding.guests', $householdId === null ? ['wedding' => $wedding] : ['wedding' => $wedding, 'panel' => 'household:'.$householdId], 303);
    }
}
