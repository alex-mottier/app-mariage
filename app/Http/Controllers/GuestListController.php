<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Guests\Public\Queries\ListGuests;
use App\Http\Requests\ListGuestsRequest;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Liste des invités d'un mariage (tâche 24a) : contrôleur mince, en lecture seule. La route exige `guests.view`
 * (`can`) ; la Query lit le mariage du contexte et renvoie un DTO, jamais un modèle (S8). La réponse est `no-store,
 * private` comme tout le back-office (`NoStoreResponses`) : la liste contient des noms de personnes.
 */
final class GuestListController extends Controller
{
    public function __invoke(ListGuestsRequest $request, ListGuests $guests): Response
    {
        return Inertia::render('wedding/guests', [
            'guests' => $guests($request->view(), $request->household(), $request->group()),
        ]);
    }
}
