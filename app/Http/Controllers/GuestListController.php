<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Permission;
use App\Domains\Guests\Public\Queries\ListGuests;
use App\Domains\Guests\Public\Queries\ShowHousehold;
use App\Http\Requests\ListGuestsRequest;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Liste des invités d'un mariage (tâche 24a) et fiche du foyer ouverte en panneau (tâche 24b) : contrôleur mince, en
 * lecture seule. La route exige `guests.view` (`can`) ; les Queries lisent le mariage du contexte et renvoient un DTO,
 * jamais un modèle (S8). `?panel=household:<id>` charge la fiche (contact compris) ; un foyer inconnu ou d'un autre
 * mariage répond 404, comme un identifiant mal formé, jamais 403 (S5). Sans panneau, la prop `household` est `null` : le
 * contact n'est lu que quand la fiche est demandée. La réponse est `no-store, private` comme tout le back-office
 * (`NoStoreResponses`) : la liste contient des noms de personnes.
 */
final class GuestListController extends Controller
{
    public function __invoke(ListGuestsRequest $request, ListGuests $guests, ShowHousehold $household): Response
    {
        $householdId = $request->panelHouseholdId();

        return Inertia::render('wedding/guests', [
            'guests' => $guests($request->view(), $request->household(), $request->group()),
            'household' => $householdId === null ? null : ($household($householdId) ?? abort(404)),
            'canEdit' => $request->user()?->can(Permission::GuestsEdit->value) === true,
        ]);
    }
}
