<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Data\GuestListView;
use App\Domains\Guests\Public\Data\GuestResponseStatus;
use App\Domains\Guests\Public\Queries\ListGuests;
use App\Domains\Guests\Public\Queries\ShowHousehold;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24a : la liste des invités en lecture, par personne ou par foyer, filtrée par foyer et par groupe. Données du
 * mariage du contexte seulement (S5, A/B) ; props en DTO sans contact (S8) ; route réservée à `guests.view` (S9).
 */

function guestsUrl(string $slug, string $query = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests'.$query;
}

/** @return array<string, mixed> */
function guestsProps(User $user, string $slug, string $query = ''): array
{
    return test()->actingAs($user)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
        ->get(guestsUrl($slug, $query))->assertOk()->json('props.guests');
}

/** Un mariage de test : deux foyers (Martin : Marie, Paul, Zoé enfant ; Bernard : Hugo), une personne seule, un groupe. */
function seedGuests(): object
{
    $martin = Household::factory()->create(['name' => 'Famille Martin', 'email' => 'martin@example.test']);
    $bernard = Household::factory()->create(['name' => 'Famille Bernard']);
    $marie = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    $paul = Person::factory()->create(['first_name' => 'Paul', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    $zoe = Person::factory()->child()->create(['first_name' => 'Zoé', 'last_name' => 'Martin', 'household_id' => $martin->id]);
    $hugo = Person::factory()->create(['first_name' => 'Hugo', 'last_name' => 'Bernard', 'household_id' => $bernard->id, 'phone' => '+41 79 000 00 00']);
    $solo = Person::factory()->create(['first_name' => 'Anouk', 'last_name' => 'Zeller', 'household_id' => Household::factory()->create(['name' => 'Famille Zeller'])->id]);
    $family = Group::factory()->create(['name' => 'Famille Léa']);
    $family->people()->attach([$marie->id, $paul->id, $zoe->id]);
    $friends = Group::factory()->create(['name' => 'Amis Tom']);
    $friends->people()->attach([$hugo->id, $marie->id]);

    return (object) compact('martin', 'bernard', 'marie', 'paul', 'zoe', 'hugo', 'solo', 'family', 'friends');
}

describe('query', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->g = seedGuests();
    });

    it('lists people by last name then first name, with household, groups and no response to give', function (): void {
        $list = app(ListGuests::class)();

        expect($list->view)->toBe(GuestListView::People)
            ->and(array_map(fn ($row) => $row->name, $list->people))->toBe(['Hugo Bernard', 'Marie Martin', 'Paul Martin', 'Zoé Martin', 'Anouk Zeller'])
            ->and($list->households)->toBe([])
            ->and($list->total)->toBe(5);

        $marie = $list->people[1];

        expect($marie->householdName)->toBe('Famille Martin')
            ->and($marie->householdId)->toBe($this->g->martin->id)
            ->and($marie->groups)->toBe(['Amis Tom', 'Famille Léa'])
            ->and($marie->response)->toBe(GuestResponseStatus::None)
            ->and($list->people[3]->kind)->toBe(PersonKind::Child)
            ->and($list->people[4]->householdId)->toBe($this->g->solo->household_id)
            ->and($list->people[4]->groups)->toBe([]);
    });

    it('lists households with their members and the groups of those members', function (): void {
        $list = app(ListGuests::class)(GuestListView::Households);

        expect($list->people)->toBe([])
            ->and(array_map(fn ($row) => $row->name, $list->households))->toBe(['Famille Bernard', 'Famille Martin', 'Famille Zeller'])
            ->and($list->households[1]->members)->toBe(['Marie Martin', 'Paul Martin', 'Zoé Martin'])
            ->and($list->households[1]->groups)->toBe(['Amis Tom', 'Famille Léa'])
            ->and($list->households[0]->members)->toBe(['Hugo Bernard'])
            ->and($list->households[0]->response)->toBe(GuestResponseStatus::None)
            ->and([$list->households[0]->answered, $list->households[0]->total])->toBe([0, 0]);
    });

    it('does not list an empty household', function (): void {
        Household::factory()->create(['name' => 'Famille Vide']);

        $names = array_map(fn ($row) => $row->name, app(ListGuests::class)(GuestListView::Households)->households);

        expect($names)->toBe(['Famille Bernard', 'Famille Martin', 'Famille Zeller']);
    });

    it('filters by household', function (): void {
        $list = app(ListGuests::class)(GuestListView::People, $this->g->bernard->id);

        expect(array_map(fn ($row) => $row->name, $list->people))->toBe(['Hugo Bernard'])
            ->and($list->householdFilter)->toBe($this->g->bernard->id)
            ->and($list->total)->toBe(5);
    });

    it('filters by group, in both views', function (): void {
        $people = app(ListGuests::class)(GuestListView::People, null, $this->g->friends->id);
        $households = app(ListGuests::class)(GuestListView::Households, null, $this->g->friends->id);

        expect(array_map(fn ($row) => $row->name, $people->people))->toBe(['Hugo Bernard', 'Marie Martin'])
            ->and(array_map(fn ($row) => $row->name, $households->households))->toBe(['Famille Bernard', 'Famille Martin'])
            ->and($households->households[1]->members)->toBe(['Marie Martin']);
    });

    it('combines the household and group filters', function (): void {
        $list = app(ListGuests::class)(GuestListView::People, $this->g->martin->id, $this->g->friends->id);

        expect(array_map(fn ($row) => $row->name, $list->people))->toBe(['Marie Martin']);
    });

    it('offers every household and group as a filter choice', function (): void {
        $list = app(ListGuests::class)();

        expect(array_map(fn ($option) => $option->name, $list->householdOptions))->toBe(['Famille Bernard', 'Famille Martin', 'Famille Zeller'])
            ->and(array_map(fn ($option) => $option->name, $list->groupOptions))->toBe(['Amis Tom', 'Famille Léa']);
    });

    it('leaves a deleted person out of the list, the count and the groups', function (): void {
        $this->g->paul->delete();

        $list = app(ListGuests::class)();

        expect($list->total)->toBe(4)
            ->and(array_map(fn ($row) => $row->name, $list->people))->not->toContain('Paul Martin');
    });

    it('reads in a fixed number of queries, however many guests there are', function (): void {
        $count = function (): array {
            DB::enableQueryLog();
            app(ListGuests::class)();
            $people = count(DB::getQueryLog());
            DB::flushQueryLog();
            app(ListGuests::class)(GuestListView::Households);
            $households = count(DB::getQueryLog());
            DB::flushQueryLog();
            DB::disableQueryLog();

            return [$people, $households];
        };

        $before = $count();

        foreach (range(1, 12) as $n) {
            $household = Household::factory()->create();
            Person::factory()->count(3)->create(['household_id' => $household->id]);
            $this->g->friends->people()->attach(Person::factory()->create()->id);
        }

        expect($count())->toBe($before);
    });

    it('never puts a contact in the list rows (S8)', function (): void {
        $json = json_encode(app(ListGuests::class)()->toArray(), JSON_THROW_ON_ERROR);
        $jsonHouseholds = json_encode(app(ListGuests::class)(GuestListView::Households)->toArray(), JSON_THROW_ON_ERROR);

        expect($json.$jsonHouseholds)->not->toContain('martin@example.test')->not->toContain('+41 79')->not->toContain('email')->not->toContain('phone');
    });
});

describe('household sheet', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->g = seedGuests();
    });

    it('returns the household with its members, contact and groups as a DTO', function (): void {
        $sheet = app(ShowHousehold::class)($this->g->martin->id);

        expect($sheet?->name)->toBe('Famille Martin')
            ->and($sheet?->email)->toBe('martin@example.test')
            ->and(array_map(fn ($member) => $member->firstName, $sheet->members ?? []))->toBe(['Marie', 'Paul', 'Zoé'])
            ->and($sheet?->members[2]->kind)->toBe(PersonKind::Child)
            ->and(array_map(fn ($group) => $group->name, $sheet->members[0]->groups))->toBe(['Amis Tom', 'Famille Léa'])
            ->and(property_exists($sheet, 'groups'))->toBeFalse();
    });

    it('sends no group of a member to a reader who cannot edit (m128, S8)', function (): void {
        $sheet = app(ShowHousehold::class)($this->g->martin->id, null, false);

        expect(array_map(fn ($member) => $member->groups, $sheet->members))->toBe([[], [], []]);
    });

    it('returns null for an unknown or malformed identifier', function (): void {
        expect(app(ShowHousehold::class)('00000000-0000-7000-8000-000000000000'))->toBeNull()
            ->and(app(ShowHousehold::class)('not-a-uuid'))->toBeNull();
    });
});

describe('isolation A/B (S5)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        [$this->householdA, $this->householdB] = $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label, 'email' => strtolower($label).'@example.test']));
        [$this->personA, $this->personB] = $this->ab->seed(fn (string $label) => Person::factory()->create([
            'first_name' => $label,
            'last_name' => $label,
            'household_id' => $label === 'A' ? $this->householdA->id : $this->householdB->id,
        ]));
        [$this->groupA, $this->groupB] = $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => $label]));
        $this->ab->inB(fn () => $this->groupB->people()->attach($this->personB->id));
        $this->ab->inA(fn () => $this->groupA->people()->attach($this->personA->id));
    });

    it('never lists a person, household or group of B from A', function (): void {
        $this->ab->attackFromA(fn () => app(ListGuests::class)());
        $this->ab->attackFromA(fn () => app(ListGuests::class)(GuestListView::Households));
    });

    it('ignores and never repeats the identifiers of B used as filters', function (): void {
        $this->ab->attackFromA(fn () => app(ListGuests::class)(GuestListView::People, $this->householdB->id));
        $this->ab->attackFromA(fn () => app(ListGuests::class)(GuestListView::People, null, $this->groupB->id));
        $this->ab->attackFromA(fn () => app(ListGuests::class)(GuestListView::Households, $this->householdB->id, $this->groupB->id));

        $list = $this->ab->inA(fn () => app(ListGuests::class)(GuestListView::People, $this->householdB->id, $this->groupB->id));

        expect($list->householdFilter)->toBeNull()
            ->and($list->groupFilter)->toBeNull()
            ->and($list->total)->toBe(1);
    });

    it('counts only the people of A', function (): void {
        $this->ab->assertAggregateEquals(fn () => app(ListGuests::class)()->total, 1);
    });

    it('does not open the household sheet of B from A', function (): void {
        $this->ab->attackFromA(fn () => app(ShowHousehold::class)($this->householdB->id));

        expect($this->ab->inA(fn () => app(ShowHousehold::class)($this->householdB->id)))->toBeNull();
    });

    it('does not leak B through the page, nor through filters of B in the query string', function (): void {
        $user = $this->ab->inA(fn () => Membership::factory()->create()->user);
        $this->actingAs($user);

        $this->ab->attackOverHttp(fn () => $this->get(guestsUrl('alpha')));

        // L'adresse demandée est répétée par Inertia (`url`) : on la retire, puis toute la page (props partagées comprises) passe
        // par `assertNoLeak`, qui cherche tous les marqueurs de B, y compris les identifiants fournis en filtre.
        $page = $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get(guestsUrl('alpha', '?household='.$this->householdB->id.'&group='.$this->groupB->id.'&view=households'))
            ->assertOk()->json();
        unset($page['url']);

        expect($page['props']['guests']['householdFilter'])->toBeNull()
            ->and($page['props']['guests']['groupFilter'])->toBeNull();
        $this->ab->assertNoLeak($page);
        $this->ab->attackOverHttp(fn () => $this->get(guestsUrl('bravo')), expectedStatus: 404);
    });
});

describe('route', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
        $this->g = seedGuests();
        $this->ab->actAsA();
    });

    it('renders the guest page for a member with the guests.view permission', function (): void {
        $this->actingAs($this->user)->get(guestsUrl('alpha'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($page) => $page->component('wedding/guests')->has('guests.people', 5)->where('guests.view', 'people'));
    });

    it('serves the households view and the filters from the query string', function (): void {
        $props = guestsProps($this->user, 'alpha', '?view=households&group='.$this->g->friends->id);

        expect($props['view'])->toBe('households')
            ->and($props['groupFilter'])->toBe($this->g->friends->id)
            ->and($props['people'])->toBe([])
            ->and($props['households'])->toHaveCount(2);
    });

    it('sends only whitelisted keys to the browser, never a contact or a health field (S8, S12)', function (): void {
        $props = guestsProps($this->user, 'alpha');

        expect(array_keys($props))->toBe(['view', 'householdFilter', 'groupFilter', 'responseFilter', 'people', 'households', 'total', 'householdOptions', 'groupOptions'])
            ->and(array_keys($props['people'][0]))->toBe(['id', 'name', 'kind', 'householdId', 'householdName', 'groups', 'response', 'plusOneAllowed', 'plusOneName', 'plusOneOfName']);
    });

    it('refuses an invalid filter without a server error', function (string $query): void {
        $this->actingAs($this->user)->get(guestsUrl('alpha', $query))->assertRedirect();
    })->with(['?household=not-a-uuid', '?group=1%27%20or%201=1', '?view=everything']);

    it('is hidden from a visitor and from an account without membership', function (): void {
        $this->get(guestsUrl('alpha'))->assertRedirect();
        $this->actingAs(User::factory()->create())->get(guestsUrl('alpha'))->assertNotFound();
    });

    it('is refused with 403 when the account has no guests.view permission (S9)', function (): void {
        Gate::define('guests.view', fn (): bool => false);

        $this->actingAs($this->user)->get(guestsUrl('alpha'))->assertForbidden();
    });

    it('carries the can:guests.view middleware on the route', function (): void {
        expect(app('router')->getRoutes()->getByName('wedding.guests')?->gatherMiddleware())->toContain('can:guests.view');
    });
});
