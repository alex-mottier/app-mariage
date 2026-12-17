<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Data\EventListData;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\GuestResponses;
use App\Domains\Guests\Internal\PlusOneLinks;
use App\Domains\Guests\Public\Data\GuestFilterOptionData;
use App\Domains\Guests\Public\Data\GuestHouseholdRowData;
use App\Domains\Guests\Public\Data\GuestListData;
use App\Domains\Guests\Public\Data\GuestListView;
use App\Domains\Guests\Public\Data\GuestPersonRowData;
use App\Domains\Guests\Public\Data\GuestResponseStatus;
use Illuminate\Support\Collection;

/**
 * Query : la liste des invités du mariage du contexte (S5 : fail-closed sans contexte, scope de `Person` et `Household`),
 * par personne ou par foyer, filtrée par foyer et par groupe. Renvoie un DTO, jamais un modèle (S8), sans contact ni
 * régime. L'appartenance aux groupes est lue par la Query publique des groupes (tâche 26 : leur gestion). Un identifiant
 * de filtre d'un autre mariage est ignoré, jamais répété ni suivi d'une ligne de B. La réponse résumée (tâche 35b : « 2/3 » par
 * foyer, répondu ou en attente par personne) vient de `GuestResponses` et se filtre (`$response`) ; un foyer se juge sur toutes ses
 * personnes invitées, pas seulement celles qui passent le filtre de groupe. Requêtes en nombre fixe : personnes (avec leur foyer),
 * groupes, foyers, événements, invitations, exceptions, réponses. Un appelant qui a déjà lu les groupes (`$memberships`) ou les
 * événements (`$events`) les passe pour ne pas les relire (m112, m126).
 */
final readonly class ListGuests
{
    public function __construct(private ListGroupMemberships $groups, private PlusOneLinks $plusOnes, private ListEvents $events, private GuestResponses $responses) {}

    public function __invoke(
        GuestListView $view = GuestListView::People,
        ?string $householdId = null,
        ?string $groupId = null,
        ?GuestResponseStatus $response = null,
        ?GroupMembershipsData $memberships = null,
        ?EventListData $events = null,
    ): GuestListData {
        $memberships ??= ($this->groups)();
        $events ??= ($this->events)();
        // Seuls « répondu » et « en attente » se filtrent : « sans événement » n'est dans aucun des deux.
        $response = $response === GuestResponseStatus::None ? null : $response;
        $households = Household::query()->orderBy('name')->get(['id', 'name']);

        // Un filtre qui ne désigne pas un foyer ou un groupe de ce mariage (inconnu, supprimé, d'un autre mariage) est
        // ignoré, puis rendu `null` : la réponse ne répète jamais un identifiant qu'elle ne connaît pas (S5).
        $householdId = $households->contains('id', $householdId) ? $householdId : null;
        $groupId = in_array($groupId, array_map(fn ($group): string => $group->id, $memberships->groups), true) ? $groupId : null;
        $everyone = Person::query()->with('household:id,name')->orderBy('last_name')->orderBy('first_name')->get();
        $summary = ($this->responses)($everyone, $events->events, $memberships->groupIdsByPerson);
        $people = $this->people($everyone, $householdId, $groupId, $memberships);

        return new GuestListData(
            $view,
            $householdId,
            $groupId,
            $response,
            $view === GuestListView::People ? $this->personRows($people, $memberships, $summary['people'], $response) : [],
            $view === GuestListView::Households ? $this->householdRows($people, $households, $householdId, $memberships, $summary['households'], $response) : [],
            Person::query()->count(),
            array_values($households->map(fn (Household $household): GuestFilterOptionData => new GuestFilterOptionData($household->id, $household->name))->all()),
            array_map(fn ($group): GuestFilterOptionData => new GuestFilterOptionData($group->id, $group->name), $memberships->groups),
        );
    }

    /**
     * Les personnes qui passent les filtres de foyer et de groupe, dans l'ordre reçu (nom puis prénom).
     *
     * @param  Collection<int, Person>  $everyone
     * @return Collection<int, Person>
     */
    private function people(Collection $everyone, ?string $householdId, ?string $groupId, GroupMembershipsData $memberships): Collection
    {
        $people = $householdId === null ? $everyone : $everyone->where('household_id', $householdId)->values();

        if ($groupId === null) {
            return $people;
        }

        $inGroup = array_flip($memberships->peopleOf($groupId));

        return $people->filter(fn (Person $person): bool => isset($inGroup[$person->id]))->values();
    }

    /**
     * @param  Collection<int, Person>  $people
     * @param  array<string, GuestResponseStatus>  $statuses
     * @return list<GuestPersonRowData>
     */
    private function personRows(Collection $people, GroupMembershipsData $memberships, array $statuses, ?GuestResponseStatus $response): array
    {
        $links = ($this->plusOnes)();
        $people = $response === null ? $people : $people->filter(fn (Person $person): bool => $statuses[$person->id] === $response);

        return array_values($people->map(fn (Person $person): GuestPersonRowData => new GuestPersonRowData(
            $person->id,
            $this->fullName($person),
            $person->kind,
            $person->household_id,
            $person->household->name ?? '',
            $this->groupNames([$person], $memberships),
            $statuses[$person->id],
            $person->plus_one_allowed,
            $links['plusOneNameOf'][$person->id] ?? null,
            $links['bringerFirstNameOf'][$person->id] ?? null,
        ))->all());
    }

    /**
     * Les foyers qui ont au moins une personne passant les filtres ; chaque foyer ne montre que ces personnes.
     *
     * @param  Collection<int, Person>  $people  déjà filtrées
     * @param  Collection<int, Household>  $households
     * @param  array<string, array{status: GuestResponseStatus, answered: int, total: int}>  $summaries
     * @return list<GuestHouseholdRowData>
     */
    private function householdRows(Collection $people, Collection $households, ?string $householdId, GroupMembershipsData $memberships, array $summaries, ?GuestResponseStatus $response): array
    {
        $byHousehold = $people->groupBy('household_id');
        $rows = [];

        foreach ($households as $household) {
            $members = $byHousehold->get($household->id);

            $summary = $summaries[$household->id] ?? ['status' => GuestResponseStatus::None, 'answered' => 0, 'total' => 0];

            if ($members === null || ($householdId !== null && $household->id !== $householdId) || ($response !== null && $summary['status'] !== $response)) {
                continue;
            }

            $rows[] = new GuestHouseholdRowData(
                $household->id,
                $household->name,
                array_values($members->map(fn (Person $person): string => $this->fullName($person))->all()),
                $this->groupNames(array_values($members->all()), $memberships),
                $summary['status'],
                $summary['answered'],
                $summary['total'],
            );
        }

        return $rows;
    }

    /**
     * @param  list<Person>  $people
     * @return list<string> noms des groupes, sans doublon, dans l'ordre alphabétique
     */
    private function groupNames(array $people, GroupMembershipsData $memberships): array
    {
        $ids = [];

        foreach ($people as $person) {
            foreach ($memberships->groupIdsByPerson[$person->id] ?? [] as $groupId) {
                $ids[$groupId] = true;
            }
        }

        $names = [];

        foreach ($memberships->groups as $group) {
            if (isset($ids[$group->id])) {
                $names[] = $group->name;
            }
        }

        return $names;
    }

    private function fullName(Person $person): string
    {
        return trim($person->first_name.' '.$person->last_name);
    }
}
