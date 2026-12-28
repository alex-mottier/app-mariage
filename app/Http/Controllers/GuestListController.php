<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Access\Public\Queries\ShowInvitationLink;
use App\Domains\Core\Public\Data\EventListData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Export\Public\Queries\ShowQrPdf;
use App\Domains\Guests\Public\Data\HouseholdEventsData;
use App\Domains\Guests\Public\Data\PersonData;
use App\Domains\Guests\Public\Queries\ListGuests;
use App\Domains\Guests\Public\Queries\ShowHousehold;
use App\Domains\Guests\Public\Queries\ShowHouseholdEvents;
use App\Domains\Guests\Public\Queries\ShowPerson;
use App\Domains\Guests\Public\Queries\ShowPersonEvents;
use App\Domains\Guests\Public\Queries\SuggestHouseholds;
use App\Http\Requests\ListGuestsRequest;
use Closure;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Liste des invités d'un mariage (tâche 24a) et fiche du foyer ouverte en panneau (tâche 24b) : contrôleur mince, en
 * lecture seule. La route exige `guests.view` (`can`) ; les Queries lisent le mariage du contexte et renvoient un DTO,
 * jamais un modèle (S8). `?panel=household:<id>` charge la fiche (contact compris) ; un foyer inconnu ou d'un autre
 * mariage répond 404, comme un identifiant mal formé, jamais 403 (S5). La section « Événements » du foyer (`householdEvents`) n'est lue que pour `events.manage`. Sans panneau, la prop `household` est `null` : le
 * contact n'est lu que quand la fiche est demandée. La réponse est `no-store, private` comme tout le back-office
 * (`NoStoreResponses`) : la liste contient des noms de personnes. `qrPdf` (état du PDF des QR, tâche 29) n'est lu que pour
 * `wedding.export`. `?panel=person:<id>` charge la fiche d'une personne (tâche 24d), son foyer en nom seulement.
 */
final class GuestListController extends Controller
{
    public function __invoke(ListGuestsRequest $request, ListGuests $guests, ShowHousehold $household, ShowInvitationLink $invitationLink, ShowHouseholdEvents $householdEvents, ShowQrPdf $qrPdf, ShowPerson $person, ShowPersonEvents $personEvents, ListGroupMemberships $groups, ListEvents $events, SuggestHouseholds $suggestions): Response
    {
        $householdId = $request->panelHouseholdId();
        $personId = $request->panelPersonId();
        $canManageEvents = $request->user()?->can(Permission::EventsManage->value) === true;
        $canEdit = $request->user()?->can(Permission::GuestsEdit->value) === true;
        $canExport = $request->user()?->can(Permission::WeddingExport->value) === true;
        // Une seule lecture des groupes et des événements par requête, partagée par la liste et le panneau (m112, m126).
        $memberships = $this->once($groups(...));
        $eventList = $this->once($events(...));

        return Inertia::render('wedding/guests', [
            // Foyers proposés (tâche 57c, m439) : adresses et noms, calculés et envoyés seulement à qui a `guests.edit` ; absents sinon.
            ...($canEdit ? ['householdSuggestions' => fn () => $suggestions()] : []),
            // Résultat de « Tout accepter » (57b : flash `merge_all`), lu une fois puis oublié.
            ...($canEdit ? ['mergeAll' => fn () => $request->session()->get('merge_all')] : []),
            'guests' => fn () => $guests($request->view(), $request->household(), $request->group(), $request->response(), $memberships(), $eventList()),
            'household' => fn () => $householdId === null ? null : ($household($householdId, $memberships(), $canEdit) ?? abort(404)),
            'canEdit' => $canEdit,
            'canExport' => $canExport,
            // PDF des QR (tâche 29) : l'état seulement, jamais un lien ; pour qui a `wedding.export` (S9, S16).
            'qrPdf' => fn () => $canExport ? $qrPdf() : null,
            // État du lien (jamais le jeton, S2) : seulement pour qui peut le gérer et seulement quand la fiche est ouverte (S8).
            'invitationLink' => fn () => $householdId !== null && $canEdit ? $invitationLink($householdId) : null,
            // Événements du foyer et exceptions par personne (tâche 27c) : seulement pour `events.manage` et la fiche ouverte (S8).
            'canManageEvents' => $canManageEvents,
            'householdEvents' => fn () => $householdId !== null && $canManageEvents ? $householdEvents($householdId, $eventList(), $memberships()) : null,
            // Fiche d'une personne (tâche 24d) : `?panel=person:<id>` ; inconnue ou d'un autre mariage = 404. Ses événements seulement pour `events.manage`.
            'person' => fn () => $personId === null ? null : ($person($personId, $memberships()) ?? abort(404)),
            'personEvents' => fn () => $personId !== null && $canManageEvents ? $this->eventsOf($person($personId, $memberships()), $personEvents, $eventList(), $memberships()) : null,
        ]);
    }

    private function eventsOf(?PersonData $person, ShowPersonEvents $events, EventListData $list, GroupMembershipsData $memberships): ?HouseholdEventsData
    {
        return $person?->householdId === null ? null : $events($person->householdId, $person->id, $list, $memberships);
    }

    /**
     * Une lecture faite une seule fois, au premier appel (les props Inertia sont paresseuses : un rechargement partiel ne
     * lit que ce qu'il montre).
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return Closure(): T
     */
    private function once(Closure $read): Closure
    {
        /** @var list<T> $memo */
        $memo = [];

        return function () use (&$memo, $read) {
            $memo[0] ??= $read();

            return $memo[0];
        };
    }
}
