<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Access\Public\Data\GroupMembershipsData;
use App\Domains\Access\Public\Queries\ListGroupMemberships;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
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
 * de filtre d'un autre mariage est ignoré, jamais répété ni suivi d'une ligne de B. Les réponses sont « en attente » tant
 * que le RSVP n'existe pas (tâche 35). Requêtes en nombre fixe : personnes (avec leur foyer), groupes, foyers.
 */
final readonly class ListGuests
{
    public function __construct(private ListGroupMemberships $groups, private PlusOneLinks $plusOnes) {}

    public function __invoke(
        GuestListView $view = GuestListView::People,
        ?string $householdId = null,
        ?string $groupId = null,
    ): GuestListData {
        $memberships = ($this->groups)();
        $households = Household::query()->orderBy('name')->get(['id', 'name']);

        // Un filtre qui ne désigne pas un foyer ou un groupe de ce mariage (inconnu, supprimé, d'un autre mariage) est
        // ignoré, puis rendu `null` : la réponse ne répète jamais un identifiant qu'elle ne connaît pas (S5).
        $householdId = $households->contains('id', $householdId) ? $householdId : null;
        $groupId = in_array($groupId, array_map(fn ($group): string => $group->id, $memberships->groups), true) ? $groupId : null;
        $people = $this->people($householdId, $groupId, $memberships);

        return new GuestListData(
            $view,
            $householdId,
            $groupId,
            $view === GuestListView::People ? $this->personRows($people, $memberships) : [],
            $view === GuestListView::Households ? $this->householdRows($people, $households, $householdId, $memberships) : [],
            Person::query()->count(),
            array_values($households->map(fn (Household $household): GuestFilterOptionData => new GuestFilterOptionData($household->id, $household->name))->all()),
            array_map(fn ($group): GuestFilterOptionData => new GuestFilterOptionData($group->id, $group->name), $memberships->groups),
        );
    }

    /**
     * Les personnes qui passent les filtres, triées par nom puis prénom, avec leur foyer.
     *
     * @return Collection<int, Person>
     */
    private function people(?string $householdId, ?string $groupId, GroupMembershipsData $memberships): Collection
    {
        $query = Person::query()->with('household:id,name')->orderBy('last_name')->orderBy('first_name');

        if ($householdId !== null) {
            $query->where('household_id', $householdId);
        }

        $people = $query->get();

        if ($groupId === null) {
            return $people;
        }

        $inGroup = array_flip($memberships->peopleOf($groupId));

        return $people->filter(fn (Person $person): bool => isset($inGroup[$person->id]))->values();
    }

    /**
     * @param  Collection<int, Person>  $people
     * @return list<GuestPersonRowData>
     */
    private function personRows(Collection $people, GroupMembershipsData $memberships): array
    {
        $links = ($this->plusOnes)();

        return array_values($people->map(fn (Person $person): GuestPersonRowData => new GuestPersonRowData(
            $person->id,
            $this->fullName($person),
            $person->kind,
            $person->household_id,
            $person->household->name ?? '',
            $this->groupNames([$person], $memberships),
            GuestResponseStatus::Pending,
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
     * @return list<GuestHouseholdRowData>
     */
    private function householdRows(Collection $people, Collection $households, ?string $householdId, GroupMembershipsData $memberships): array
    {
        $byHousehold = $people->groupBy('household_id');
        $rows = [];

        foreach ($households as $household) {
            $members = $byHousehold->get($household->id);

            if ($members === null || ($householdId !== null && $household->id !== $householdId)) {
                continue;
            }

            $rows[] = new GuestHouseholdRowData(
                $household->id,
                $household->name,
                array_values($members->map(fn (Person $person): string => $this->fullName($person))->all()),
                $this->groupNames(array_values($members->all()), $memberships),
                GuestResponseStatus::Pending,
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
