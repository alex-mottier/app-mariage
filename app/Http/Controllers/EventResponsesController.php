<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Public\Queries\ListHouseholdResponses;
use App\Domains\Guests\Public\Queries\ShowEventResponses;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Écran « Réponses » d'un événement (tâche 35a) : qui vient, qui ne vient pas, qui n'a pas répondu, avec les compteurs, et, pour
 * un foyer choisi (`?household=<id>`), l'historique de ses envois. Lecture seule, réservée à `rsvp.manage` (`can`, S9). Les Queries
 * cherchent dans le mariage du contexte et rendent un DTO, jamais un modèle (S5, S8) ; un événement ou un foyer inconnu, mal
 * formé ou d'un autre mariage répond 404, jamais 403. La route n'est pas nommée : le client l'appelle par l'action du contrôleur
 * (une route nommée de plus entrerait dans l'objet `wedding` de Wayfinder, que l'entrée du back-office importe en entier).
 */
final class EventResponsesController extends Controller
{
    public function show(Request $request, Wedding $wedding, string $event, ShowEventResponses $responses, ListHouseholdResponses $history, ListEvents $events): Response
    {
        $household = $request->input('household');

        return Inertia::render('wedding/event-responses', [
            'responses' => $responses($event) ?? abort(404),
            // Only the id and the name feed the tab bar: no venue, address or map link goes to the page (least data).
            'events' => array_map(static fn (EventData $event): array => ['id' => $event->id, 'name' => $event->name], $events()->events),
            'history' => is_string($household) ? ($history($household) ?? abort(404)) : null,
        ]);
    }
}
