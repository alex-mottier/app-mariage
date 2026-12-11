<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Actions\CreateEvent;
use App\Domains\Core\Public\Actions\CreateEvents;
use App\Domains\Core\Public\Actions\DeleteEvent;
use App\Domains\Core\Public\Actions\UpdateEvent;
use App\Domains\Core\Public\Exceptions\EventLimitReached;
use App\Domains\Core\Public\Queries\CountRemainingEventSlots;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Core\Public\Queries\ShowEvent;
use App\Domains\Guests\Public\Queries\CountEventResponses;
use App\Domains\Guests\Public\Queries\ShowEventInvitations;
use App\Http\Requests\NewEventsRequest;
use App\Http\Requests\SaveEventRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Écran « Événements » (tâche 27a) : la liste, le panneau d'un événement (`?panel=event:<id>`) et les écritures. Toutes les
 * routes exigent `events.manage` (`can`) ; le contrôleur ne fait que déléguer aux Actions et Queries, qui travaillent dans le
 * mariage du contexte et renvoient un DTO, jamais un modèle (S5, S8). Un événement inconnu ou d'un autre mariage répond 404,
 * comme un identifiant mal formé, jamais 403. Après écriture, redirection vers la liste, le panneau de l'événement ouvert
 * (ou fermé après suppression).
 */
final class EventController extends Controller
{
    public function index(Request $request, ListEvents $events, ShowEvent $event, ShowEventInvitations $invitations): Response
    {
        $panel = $request->input('panel');
        $panel = is_string($panel) ? $panel : '';
        $eventId = str_starts_with($panel, 'event:') ? substr($panel, strlen('event:')) : null;

        return Inertia::render('wedding/events', [
            'events' => $events(),
            'invitations' => $invitations(),
            'event' => $eventId === null ? null : ($event($eventId) ?? abort(404)),
        ]);
    }

    public function store(SaveEventRequest $request, Wedding $wedding, CreateEvent $create): RedirectResponse
    {
        try {
            $id = $create($request->toInput());
        } catch (EventLimitReached) {
            throw $this->limitReached('name');
        }

        return $this->toPanel($wedding, $id);
    }

    public function storeMany(NewEventsRequest $request, Wedding $wedding, CreateEvents $create): RedirectResponse
    {
        try {
            $create($request->names());
        } catch (EventLimitReached) {
            throw $this->limitReached('names');
        }

        return to_route('wedding.events', ['wedding' => $wedding], 303);
    }

    public function update(SaveEventRequest $request, Wedding $wedding, string $event, UpdateEvent $update): RedirectResponse
    {
        $update($event, $request->toInput());

        return $this->toPanel($wedding, $event);
    }

    public function destroy(Request $request, Wedding $wedding, string $event, DeleteEvent $delete, CountEventResponses $responses, RecordAuditEvent $audit): RedirectResponse
    {
        $answered = $responses($event);
        $delete($event);

        // m85 : `Core` ne peut appeler ni `Guests` ni `Compliance`, c'est donc ici qu'une suppression d'événement déjà répondu est journalisée.
        if ($answered > 0) {
            $audit(AuditAction::EventDeleted, $request->user(), meta: ['responses' => $answered]);
        }

        return to_route('wedding.events', ['wedding' => $wedding], 303);
    }

    private function toPanel(Wedding $wedding, string $eventId): RedirectResponse
    {
        return to_route('wedding.events', ['wedding' => $wedding, 'panel' => 'event:'.strtolower($eventId)], 303);
    }

    private function limitReached(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => __('events.limit_reached', ['max' => (string) CountRemainingEventSlots::maxEvents()])]);
    }
}
