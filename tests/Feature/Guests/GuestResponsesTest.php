<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Data\GuestListView;
use App\Domains\Guests\Public\Data\GuestResponseStatus;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use App\Domains\Guests\Public\Queries\ListGuests;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 35b : la réponse résumée de chaque foyer (« 2/3 ») et de chaque personne, et son filtre. S5 : A/B ; S8 : DTO
 * minimal ; nombre de requêtes fixe ; m112 et m126 : une seule lecture des événements et des groupes par requête.
 */

/** @param  list<array{Person, Event, bool}>  $answers */
function grSend(string $householdId, array $answers): void
{
    app(SubmitRsvp::class)($householdId, array_map(fn (array $a): RsvpAnswerInput => new RsvpAnswerInput($a[0]->id, $a[1]->id, $a[2]), $answers), []);
}

/** @return array<string, array{GuestResponseStatus, int, int}> nom du foyer => [statut, répondu, total] */
function grHouseholds(?GuestResponseStatus $filter = null, ?string $groupId = null): array
{
    $rows = app(ListGuests::class)(GuestListView::Households, null, $groupId, $filter)->households;

    return collect($rows)->mapWithKeys(fn ($row): array => [$row->name => [$row->response, $row->answered, $row->total]])->all();
}

/** @return array<string, GuestResponseStatus> prénom => statut */
function grPeople(?GuestResponseStatus $filter = null): array
{
    $rows = collect(app(ListGuests::class)(GuestListView::People, null, null, $filter)->people)->mapWithKeys(fn ($row): array => [explode(' ', $row->name)[0] => $row->response])->all();
    ksort($rows);

    return $rows;
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(function (string $label): Household {
        $event = Event::factory()->create(['name' => $label]);
        $group = Group::factory()->create(['name' => $label]);
        $household = Household::factory()->create(['name' => $label]);
        $person = Person::factory()->create(['first_name' => $label, 'household_id' => $household->id]);
        $group->people()->attach($person->id);
        app(InviteGroupToEvent::class)($event->id, $group->id);
        grSend($household->id, [[$person, $event, true]]);

        return $household;
    });

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->guests = Group::factory()->create(['name' => 'Invités']);
    $this->vips = Group::factory()->create(['name' => 'Proches']);
    $this->martin = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anna', 'last_name' => null, 'household_id' => $this->martin->id]);
    $this->ben = Person::factory()->create(['first_name' => 'Ben', 'last_name' => null, 'household_id' => $this->martin->id]);
    $this->cleo = Person::factory()->child()->create(['first_name' => 'Cléo', 'last_name' => null, 'household_id' => $this->martin->id]);
    $this->bernard = Household::factory()->create(['name' => 'Famille Bernard']);
    $this->hugo = Person::factory()->create(['first_name' => 'Hugo', 'last_name' => null, 'household_id' => $this->bernard->id]);
    $this->zeller = Household::factory()->create(['name' => 'Famille Zeller']);
    $this->zoe = Person::factory()->create(['first_name' => 'Zoé', 'last_name' => null, 'household_id' => $this->zeller->id]);
    $this->guests->people()->attach([$this->anna->id, $this->ben->id, $this->cleo->id, $this->hugo->id]);
    $this->vips->people()->attach([$this->hugo->id]);
    app(InviteGroupToEvent::class)($this->ceremony->id, $this->guests->id);
});

describe('summary', function (): void {
    it('counts the invited people of a household who answered, as answered over total', function (): void {
        grSend($this->martin->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, false]]);

        expect(grHouseholds())->toBe([
            'A' => [GuestResponseStatus::Answered, 1, 1],
            'Famille Bernard' => [GuestResponseStatus::Pending, 0, 1],
            'Famille Martin' => [GuestResponseStatus::Pending, 2, 3],
            'Famille Zeller' => [GuestResponseStatus::None, 0, 0],
        ])->and(grPeople())->toBe(['A' => GuestResponseStatus::Answered, 'Anna' => GuestResponseStatus::Answered, 'Ben' => GuestResponseStatus::Answered, 'Cléo' => GuestResponseStatus::Pending, 'Hugo' => GuestResponseStatus::Pending, 'Zoé' => GuestResponseStatus::None]);
    });

    it('marks a household answered once every invited person answered, a no included', function (): void {
        grSend($this->martin->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, false], [$this->cleo, $this->ceremony, false]]);

        expect(grHouseholds()['Famille Martin'])->toBe([GuestResponseStatus::Answered, 3, 3]);
    });

    it('asks for an answer to every event the person is invited to', function (): void {
        app(InviteGroupToEvent::class)($this->dinner->id, $this->vips->id);
        grSend($this->bernard->id, [[$this->hugo, $this->ceremony, true]]);

        expect(grPeople()['Hugo'])->toBe(GuestResponseStatus::Pending);

        grSend($this->bernard->id, [[$this->hugo, $this->dinner, true]]);

        expect(grPeople()['Hugo'])->toBe(GuestResponseStatus::Answered);
    });

    it('leaves out an event closed to answers, and a person whom a negative exception uninvites', function (): void {
        $this->ceremony->update(['rsvp_enabled' => false]);

        expect(grPeople()['Anna'])->toBe(GuestResponseStatus::None);

        $this->ceremony->update(['rsvp_enabled' => true]);
        app(SetPersonEventException::class)($this->ceremony->id, $this->cleo->id, false);

        expect(grHouseholds()['Famille Martin'])->toBe([GuestResponseStatus::Pending, 0, 2])
            ->and(grPeople()['Cléo'])->toBe(GuestResponseStatus::None);
    });

    it('counts a plus one with the events of the person who brings them', function (): void {
        $plusOne = Person::factory()->create(['first_name' => 'Plus', 'last_name' => null, 'household_id' => $this->bernard->id, 'plus_one_of' => $this->hugo->id]);
        grSend($this->bernard->id, [[$this->hugo, $this->ceremony, true]]);

        expect(grHouseholds()['Famille Bernard'])->toBe([GuestResponseStatus::Pending, 1, 2])
            ->and(grPeople()[$plusOne->first_name])->toBe(GuestResponseStatus::Pending);
    });

    it('never counts a deleted person', function (): void {
        $this->cleo->delete();

        expect(grHouseholds()['Famille Martin'])->toBe([GuestResponseStatus::Pending, 0, 2]);
    });
});

describe('filter', function (): void {
    beforeEach(function (): void {
        grSend($this->martin->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, false], [$this->cleo, $this->ceremony, true]]);
    });

    it('keeps the answered households, or those still waiting', function (): void {
        expect(array_keys(grHouseholds(GuestResponseStatus::Answered)))->toBe(['A', 'Famille Martin'])
            ->and(array_keys(grHouseholds(GuestResponseStatus::Pending)))->toBe(['Famille Bernard'])
            ->and(array_keys(grHouseholds()))->toBe(['A', 'Famille Bernard', 'Famille Martin', 'Famille Zeller']);
    });

    it('keeps the answered people, or those still waiting, and never one with nothing to answer', function (): void {
        expect(array_keys(grPeople(GuestResponseStatus::Answered)))->toBe(['A', 'Anna', 'Ben', 'Cléo'])
            ->and(array_keys(grPeople(GuestResponseStatus::Pending)))->toBe(['Hugo']);
    });

    it('judges a household on all its people, not only on the ones the group filter keeps', function (): void {
        $this->guests->people()->detach($this->cleo->id);
        $this->vips->people()->attach($this->cleo->id);
        $this->ceremony->update(['rsvp_enabled' => true]);

        $rows = app(ListGuests::class)(GuestListView::Households, null, $this->vips->id, GuestResponseStatus::Pending)->households;

        expect(array_map(fn ($row) => [$row->name, $row->members], $rows))->toBe([['Famille Bernard', ['Hugo']]]);
    });

    it('does not filter on the status without event, and sends back the filter it applied', function (): void {
        $list = app(ListGuests::class)(GuestListView::Households, null, null, GuestResponseStatus::None);

        expect($list->responseFilter)->toBeNull()
            ->and($list->households)->toHaveCount(4)
            ->and(app(ListGuests::class)(GuestListView::People, null, null, GuestResponseStatus::Pending)->responseFilter)->toBe(GuestResponseStatus::Pending);
    });
});

describe('queries', function (): void {
    it('reads in a fixed number of queries, however many households there are', function (): void {
        $count = function (): int {
            DB::enableQueryLog();
            app(ListGuests::class)(GuestListView::Households);
            app(ListGuests::class)(GuestListView::People);
            $total = count(DB::getQueryLog());
            DB::flushQueryLog();
            DB::disableQueryLog();

            return $total;
        };

        $before = $count();

        foreach (range(1, 10) as $n) {
            $household = Household::factory()->create();
            $people = Person::factory()->count(3)->create(['household_id' => $household->id]);
            $this->guests->people()->attach($people->pluck('id')->all());
            grSend($household->id, [[$people[0], $this->ceremony, true]]);
        }

        expect($count())->toBe($before);
    });
});

describe('route', function (): void {
    /** @return array<string, mixed> */
    $page = function (string $query = ''): array {
        return test()->actingAs(test()->user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get('https://'.config('hosts.app').'/w/alpha/guests'.$query)->assertOk()->json('props');
    };

    it('serves the response filter from the query string, in the households view', function () use ($page): void {
        grSend($this->martin->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, true], [$this->cleo, $this->ceremony, true]]);

        $props = $page('?view=households&response=answered')['guests'];

        expect($props['responseFilter'])->toBe('answered')
            ->and(array_column($props['households'], 'name'))->toBe(['A', 'Famille Martin'])
            ->and(array_keys($props['households'][1]))->toBe(['id', 'name', 'members', 'groups', 'response', 'answered', 'total'])
            ->and([$props['households'][1]['answered'], $props['households'][1]['total']])->toBe([3, 3]);
    });

    it('refuses an unknown response filter, and the status without event, without a server error', function (string $query): void {
        $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/guests'.$query)->assertRedirect();
    })->with(['?response=yes', '?response=none', '?response[]=pending']);

    it('reads the events and the groups once for the page, panel open included (m112, m126)', function () use ($page): void {
        $this->actingAs($this->user);
        $tables = function (string $query) use ($page): array {
            DB::enableQueryLog();
            $page($query);
            $sql = array_column(DB::getQueryLog(), 'query');
            DB::flushQueryLog();
            DB::disableQueryLog();

            return [
                'events' => count(array_filter($sql, fn (string $q): bool => str_starts_with($q, 'select') && str_contains($q, 'from "events"'))),
                'groups' => count(array_filter($sql, fn (string $q): bool => str_starts_with($q, 'select') && str_contains($q, 'from "groups"'))),
            ];
        };

        $closed = $tables('');
        $open = $tables('?panel=household:'.$this->martin->id);
        $person = $tables('?panel=person:'.$this->anna->id);

        expect($closed)->toBe(['events' => 1, 'groups' => 1])
            ->and($open)->toBe($closed)
            ->and($person)->toBe($closed);
    });

    it('sends the groups of the members to an editor only (m128, S8)', function () use ($page): void {
        $with = $page('?panel=household:'.$this->martin->id)['household'];

        Gate::define('guests.edit', fn (): bool => false);
        $without = $page('?panel=household:'.$this->martin->id)['household'];

        expect(array_column($with['members'], 'groups'))->each->not->toBe([])
            ->and(array_column($without['members'], 'groups'))->toBe([[], [], []])
            ->and(array_key_exists('groups', $without))->toBeFalse();
    });
});

describe('isolation A/B (S5)', function (): void {
    it('counts nothing of the other wedding, in the rows, the totals or the filter', function (): void {
        $this->ab->attackFromA(fn () => app(ListGuests::class)(GuestListView::Households, null, null, GuestResponseStatus::Answered));
        $this->ab->attackFromA(fn () => app(ListGuests::class)(GuestListView::People, null, null, GuestResponseStatus::Pending));

        $this->ab->inB(function (): void {
            expect(array_values(grHouseholds(GuestResponseStatus::Answered)))->toBe([[GuestResponseStatus::Answered, 1, 1]]);
        });

        $this->ab->actAsA();

        expect(array_keys(grHouseholds(GuestResponseStatus::Answered)))->toBe(['A']);
    });
});
