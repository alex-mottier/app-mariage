<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Public\Actions\RevealPeopleHealth;
use App\Domains\Guests\Public\Data\EventResponseRowData;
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
 *
 * Allergies (35c, S12) : la prop `health` n'existe que pour un compte qui détient `guests.health.view` ; sans ce droit, la clé est
 * absente des props (pas seulement vide) et rien n'est déchiffré. La lecture est journalisée (m389) ; la prop est une closure, évaluée seulement si elle est demandée (un rechargement partiel `only: ['history']` ne déchiffre ni ne journalise rien). La page n'est jamais mise
 * en cache (`NoStoreResponses`) et son historique est chiffré (`EncryptHistory`), tous deux posés sur l'hôte du back-office.
 */
final class EventResponsesController extends Controller
{
    public function show(Request $request, Wedding $wedding, string $event, ShowEventResponses $responses, ListHouseholdResponses $history, ListEvents $events, RevealPeopleHealth $health): Response
    {
        $household = $request->input('household');
        $data = $responses($event) ?? abort(404);

        $props = [
            'responses' => $data,
            // Only the id and the name feed the tab bar: no venue, address or map link goes to the page (least data).
            'events' => array_map(static fn (EventData $event): array => ['id' => $event->id, 'name' => $event->name], $events()->events),
            'history' => is_string($household) ? ($history($household) ?? abort(404)) : null,
        ];

        $user = $request->user();

        if ($user !== null && $user->can(Permission::GuestsHealthView->value)) {
            // Closure: Inertia only evaluates it when the prop is requested, so a partial reload (`only: ['history']`) neither decrypts nor audits.
            $props['health'] = fn (): array => $health(array_map(static fn (EventResponseRowData $row): string => $row->personId, $data->rows), $user);
        }

        return Inertia::render('wedding/event-responses', $props);
    }
}
