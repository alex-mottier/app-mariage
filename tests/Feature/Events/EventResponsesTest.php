<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Actions\DeleteEvent;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Domains\Guests\Public\Actions\InviteGroupToEvent;
use App\Domains\Guests\Public\Actions\SetPersonEventException;
use App\Domains\Guests\Public\Actions\SubmitRsvp;
use App\Domains\Guests\Public\Data\CompanionChange;
use App\Domains\Guests\Public\Data\CompanionChangeKind;
use App\Domains\Guests\Public\Data\CompanionInput;
use App\Domains\Guests\Public\Data\EventResponseStatus;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use App\Domains\Guests\Public\Queries\CountEventResponses;
use App\Domains\Guests\Public\Queries\ListHouseholdResponses;
use App\Domains\Guests\Public\Queries\ShowEventResponses;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 35a : réponses par événement (compteurs oui / non / en attente), historique d'un foyer (lu dans `rsvp_submissions`, +1
 * compris, m174) et personnes supprimées hors des totaux (m134). S5 : A/B ; S8 : DTO sans santé ; S9 : `rsvp.manage`.
 */

function erUrl(string $slug, string $eventId, string $query = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/events/'.$eventId.'/responses'.$query;
}

/** @param  list<array{Person, Event, bool}>  $answers */
function erSend(string $householdId, array $answers, array $companions = []): void
{
    app(SubmitRsvp::class)($householdId, array_map(fn (array $a): RsvpAnswerInput => new RsvpAnswerInput($a[0]->id, $a[1]->id, $a[2]), $answers), $companions);
}

/** @return array<string, EventResponseStatus> prénom => statut */
function erStatuses(string $eventId): array
{
    $data = app(ShowEventResponses::class)($eventId);

    return collect($data->rows)->mapWithKeys(fn ($row): array => [$row->name => $row->status])->all();
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(function (string $label): Household {
        $event = Event::factory()->create(['name' => $label]);
        $household = Household::factory()->create(['name' => $label]);
        $person = Person::factory()->create(['first_name' => $label, 'household_id' => $household->id]);
        $group = Group::factory()->create(['name' => $label]);
        $group->people()->attach($person->id);
        app(InviteGroupToEvent::class)($event->id, $group->id);
        erSend($household->id, [[$person, $event, true]]);

        return $household;
    });

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->ceremony = Event::factory()->create(['name' => 'Cérémonie', 'starts_at' => '2027-06-12 15:00']);
    $this->dinner = Event::factory()->create(['name' => 'Repas', 'starts_at' => '2027-06-12 19:00']);
    $this->household = Household::factory()->create(['name' => 'Famille Martin']);
    $this->anna = Person::factory()->create(['first_name' => 'Anna', 'last_name' => null, 'household_id' => $this->household->id, 'plus_one_allowed' => true]);
    $this->ben = Person::factory()->create(['first_name' => 'Ben', 'last_name' => null, 'household_id' => $this->household->id]);
    $this->cleo = Person::factory()->create(['first_name' => 'Cléo', 'last_name' => null, 'household_id' => Household::factory()->create(['name' => 'Famille Blanc'])->id]);
    $this->family = Group::factory()->create(['name' => 'Famille']);
    $this->family->people()->attach([$this->anna->id, $this->ben->id, $this->cleo->id]);
    app(InviteGroupToEvent::class)($this->ceremony->id, $this->family->id);
    app(InviteGroupToEvent::class)($this->dinner->id, $this->family->id);
    $this->ab->actAsA();
});

describe('counts and rows', function (): void {
    it('counts yes, no and pending among the invited people', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, false]]);

        $data = app(ShowEventResponses::class)($this->ceremony->id);

        expect($data->yes)->toBe(1)->and($data->no)->toBe(1)->and($data->pending)->toBe(1)
            ->and(array_map(fn ($row): string => $row->name.':'.$row->status->value, $data->rows))->toBe(['Cléo:pending', 'Anna:yes', 'Ben:no'])
            ->and($data->rows[1]->answeredAt)->not->toBeNull()
            ->and($data->rows[0]->answeredAt)->toBeNull()
            ->and(app(ShowEventResponses::class)($this->dinner->id)->pending)->toBe(3);
    });

    it('follows the invitations: a negative exception removes the person, a positive one adds them', function (): void {
        $outsider = Person::factory()->create(['first_name' => 'Dan', 'last_name' => null, 'household_id' => $this->household->id]);
        app(SetPersonEventException::class)($this->ceremony->id, $this->ben->id, false);
        app(SetPersonEventException::class)($this->ceremony->id, $outsider->id, true);

        expect(array_keys(erStatuses($this->ceremony->id)))->toEqualCanonicalizing(['Anna', 'Cléo', 'Dan']);
    });

    it('counts a plus-one as invited like the person who brings them', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true]], [new CompanionChange($this->anna->id, new CompanionInput('Paul', 'Durand'))]);

        $statuses = erStatuses($this->ceremony->id);

        expect($statuses)->toHaveKey('Paul Durand')->and($statuses['Paul Durand'])->toBe(EventResponseStatus::Yes);
    });

    it('does not count the answers of a person who is no longer invited', function (): void {
        erSend($this->household->id, [[$this->ben, $this->ceremony, true]]);
        app(SetPersonEventException::class)($this->ceremony->id, $this->ben->id, false);

        expect(app(ShowEventResponses::class)($this->ceremony->id)->yes)->toBe(0);
    });

    it('answers null for an unknown, malformed or deleted event', function (): void {
        app(DeleteEvent::class)($this->dinner->id);

        expect(app(ShowEventResponses::class)(fake()->uuid()))->toBeNull()
            ->and(app(ShowEventResponses::class)('nope'))->toBeNull()
            ->and(app(ShowEventResponses::class)($this->dinner->id))->toBeNull();
    });
});

describe('soft deleted people (m134)', function (): void {
    it('leaves a deleted household out of the totals and of the event count', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, true]]);
        expect(app(CountEventResponses::class)($this->ceremony->id))->toBe(2);

        app(DeleteHousehold::class)($this->user, $this->household->id);

        expect(app(CountEventResponses::class)($this->ceremony->id))->toBe(0)
            ->and(app(ShowEventResponses::class)($this->ceremony->id)->yes)->toBe(0)
            ->and(array_keys(erStatuses($this->ceremony->id)))->toBe(['Cléo']);
    });

    it('leaves a deleted person out of the count, and keeps the others', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true], [$this->ben, $this->ceremony, true]]);
        $this->ben->delete();

        expect(app(CountEventResponses::class)($this->ceremony->id))->toBe(1);
    });
});

describe('household history', function (): void {
    it('lists the sends, newest first, with the names and the status, and nothing else', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true]]);
        $this->travel(1)->minute();
        erSend($this->household->id, [[$this->anna, $this->ceremony, false], [$this->ben, $this->dinner, true]]);

        $log = app(ListHouseholdResponses::class)($this->household->id);

        expect($log->householdName)->toBe('Famille Martin')
            ->and($log->submissions)->toHaveCount(2)
            ->and($log->submissions[0]->answers)->toHaveCount(2)
            ->and($log->submissions[0]->answers[0]->personName)->toBe('Anna')
            ->and($log->submissions[0]->answers[0]->eventName)->toBe('Cérémonie')
            ->and($log->submissions[0]->answers[0]->status->value)->toBe('no')
            ->and($log->submissions[1]->answers)->toHaveCount(1)
            ->and($log->submissions[0]->sentAt)->toBeGreaterThan($log->submissions[1]->sentAt);

        $json = json_encode($log->toArray(), JSON_THROW_ON_ERROR);
        expect($json)->not->toMatch('/health|allerg|diet|regime|email|phone/i');
    });

    it('stores only identifiers and the status in the journal (S12)', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true]], [new CompanionChange($this->anna->id, new CompanionInput('Paul', 'Durand'))]);

        foreach (RsvpSubmission::query()->where('household_id', $this->household->id)->get() as $submission) {
            foreach ($submission->answers as $entry) {
                expect(array_keys($entry))->toBeIn([['person_id', 'event_id', 'status'], ['companion', 'person_id']]);
            }
        }

        expect(json_encode(RsvpSubmission::query()->where('household_id', $this->household->id)->get()->pluck('answers'), JSON_THROW_ON_ERROR))->not->toContain('Paul')->not->toContain('Durand');
    });

    it('records the companion added, renamed and removed, with the id and no name (m174)', function (): void {
        $send = fn (?CompanionInput $input) => erSend($this->household->id, [[$this->anna, $this->ceremony, true]], [new CompanionChange($this->anna->id, $input)]);
        $send(new CompanionInput('Paul', 'Durand'));
        $plusOne = Person::query()->where('plus_one_of', $this->anna->id)->firstOrFail();
        $send(new CompanionInput('Paul', 'Dupont'));
        $send(new CompanionInput('Paul', 'Dupont'));
        $send(null);
        $send(null);

        $changes = RsvpSubmission::query()->where('household_id', $this->household->id)->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (RsvpSubmission $s): array => collect($s->answers)->whereNotNull('companion')->map(fn (array $e): string => $e['companion'].':'.($e['person_id'] === $plusOne->id ? 'plus-one' : '?'))->values()->all())->all();

        expect($changes)->toBe([['added:plus-one'], ['renamed:plus-one'], [], ['removed:plus-one'], []]);
    });

    it('shows the companion changes and says the removed plus-one is gone, without their name', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true]], [new CompanionChange($this->anna->id, new CompanionInput('Paul', 'Durand'))]);
        erSend($this->household->id, [[$this->anna, $this->ceremony, true]], [new CompanionChange($this->anna->id, null)]);

        $log = app(ListHouseholdResponses::class)($this->household->id);
        $kinds = collect($log->submissions)->flatMap(fn ($s) => collect($s->companions))->map(fn ($c): array => [$c->kind, $c->personName])->sortBy(fn (array $c): string => $c[0]->value)->values()->all();

        expect($kinds)->toBe([[CompanionChangeKind::Added, null], [CompanionChangeKind::Removed, null]])
            ->and(json_encode($log->toArray(), JSON_THROW_ON_ERROR))->not->toContain('Paul');
    });

    it('answers null for an unknown or deleted household', function (): void {
        app(DeleteHousehold::class)($this->user, $this->household->id);

        expect(app(ListHouseholdResponses::class)($this->household->id))->toBeNull()
            ->and(app(ListHouseholdResponses::class)('nope'))->toBeNull();
    });
});

describe('screen and permission (S9)', function (): void {
    it('guards the route with rsvp.manage, read only', function (): void {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r): bool => str_ends_with($r->uri(), 'events/{event}/responses'));

        expect($route->gatherMiddleware())->toContain('can:rsvp.manage')->and($route->methods())->toBe(['GET', 'HEAD']);
    });

    it('renders the page with the DTO props, private and not cached', function (): void {
        erSend($this->household->id, [[$this->anna, $this->ceremony, true]]);

        $this->actingAs($this->user)->get(erUrl('alpha', $this->ceremony->id, '?household='.$this->household->id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn ($page) => $page->component('wedding/event-responses')
                ->where('responses.yes', 1)
                ->where('responses.event.name', 'Cérémonie')
                ->where('history.householdName', 'Famille Martin')
                ->has('events', 3));
    });

    it('shares only the id and the name of the events with the page', function (): void {
        $this->actingAs($this->user)->get(erUrl('alpha', $this->ceremony->id))->assertOk()
            ->assertInertia(function ($page): void {
                foreach ($page->toArray()['props']['events'] as $event) {
                    expect(array_keys($event))->toEqualCanonicalizing(['id', 'name']);
                }
            });
    });

    it('has no history without a household', function (): void {
        $this->actingAs($this->user)->get(erUrl('alpha', $this->ceremony->id))->assertOk()->assertInertia(fn ($page) => $page->where('history', null));
    });

    it('answers 403 without rsvp.manage', function (): void {
        Gate::define('rsvp.manage', fn (): bool => false);

        $this->actingAs($this->user)->get(erUrl('alpha', $this->ceremony->id))->assertForbidden();
    });

    it('answers 404 to an unknown event or household, and to a malformed id', function (): void {
        $this->actingAs($this->user);

        $this->get(erUrl('alpha', fake()->uuid()))->assertNotFound();
        $this->get(erUrl('alpha', 'nope'))->assertNotFound();
        $this->get(erUrl('alpha', $this->ceremony->id, '?household='.fake()->uuid()))->assertNotFound();
        $this->get(erUrl('alpha', $this->ceremony->id, '?household=nope'))->assertNotFound();
    });

    it('is hidden from a visitor', function (): void {
        $this->get(erUrl('alpha', $this->ceremony->id))->assertRedirect();
    });
});

describe('isolation A/B (S5)', function (): void {
    it('never reads B through the Queries', function (): void {
        $eventB = $this->ab->inB(fn () => Event::query()->firstOrFail());
        $householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());

        $this->ab->assertBlocked(fn () => app(ShowEventResponses::class)($eventB->id));
        $this->ab->assertBlocked(fn () => app(ListHouseholdResponses::class)($householdB->id));
        $this->ab->attackFromA(fn () => app(ShowEventResponses::class)($this->ceremony->id));
        $this->ab->assertAggregateEquals(fn () => app(CountEventResponses::class)($this->ceremony->id), 0);

        expect($this->ab->inA(fn () => app(ShowEventResponses::class)($eventB->id)))->toBeNull()
            ->and($this->ab->inA(fn () => app(ListHouseholdResponses::class)($householdB->id)))->toBeNull();
    });

    it('answers 404 to an event or a household of B and leaks nothing of B over HTTP', function (): void {
        $eventB = $this->ab->inB(fn () => Event::query()->firstOrFail());
        $householdB = $this->ab->inB(fn () => Household::query()->firstOrFail());
        $this->actingAs($this->user);

        $this->get(erUrl('alpha', $eventB->id))->assertNotFound();
        $this->get(erUrl('alpha', $this->ceremony->id, '?household='.$householdB->id))->assertNotFound();
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->user)->get(erUrl('alpha', $this->ceremony->id)));
        $this->ab->assertBIntact();
    });

    it('refuses to read without a wedding context (fail-closed)', function (): void {
        app(WeddingContext::class)->clear();

        expect(fn () => app(ShowEventResponses::class)($this->ceremony->id))->toThrow(MissingWeddingContext::class)
            ->and(fn () => app(ListHouseholdResponses::class)($this->household->id))->toThrow(MissingWeddingContext::class);
    });
});
