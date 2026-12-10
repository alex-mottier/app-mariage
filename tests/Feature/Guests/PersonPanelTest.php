<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Core\Internal\Event;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\EventPersonException;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\UpdatePerson;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Queries\ShowPerson;
use App\Http\Controllers\PersonController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24d : la fiche d'une personne (lecture, panneau `?panel=person:<id>`) et l'ajout d'un invité seul (foyer créé avec lui, ou
 * rattaché). Mariage du contexte seulement (S5, A/B) ; lecture `guests.view`, écriture `guests.edit` (S9) ; ni régime ni santé (S8, S12).
 */

function peopleUrl(string $slug, string $path = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests/people'.$path;
}

function personPayload(string $first = 'Marie', array $change = []): array
{
    return array_replace(['first_name' => $first, 'last_name' => 'Martin', 'kind' => 'adult', 'email' => 'marie@example.test', 'phone' => '+41 79 123 45 67'], $change);
}

function personInput(string $first = 'Marie', ?string $householdId = null, PersonKind $kind = PersonKind::Adult): PersonInput
{
    return new PersonInput($first, 'Martin', $kind, null, null, $householdId);
}

function inertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))];
}

describe('actions', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->actor = Membership::factory()->create()->user;
        $this->ab->actAsA();
    });

    it('creates a person with a household of one, named after the person', function (): void {
        $id = app(CreatePerson::class)($this->actor, new PersonInput('Marie', 'Martin', PersonKind::Child, 'm@example.test', '+41 79 000 00 00'));

        $person = Person::query()->with('household')->findOrFail($id);

        expect($person->first_name)->toBe('Marie')
            ->and($person->kind)->toBe(PersonKind::Child)
            ->and($person->email)->toBe('m@example.test')
            ->and($person->household?->name)->toBe('Marie Martin')
            ->and(Household::query()->count())->toBe(1)
            ->and($person->household?->people()->count())->toBe(1);
    });

    it('names the household after a person without last name', function (): void {
        $id = app(CreatePerson::class)($this->actor, new PersonInput('Marie', null, PersonKind::Adult, null, null));

        expect(Person::query()->with('household')->findOrFail($id)->household?->name)->toBe('Marie');
    });

    it('attaches a person to an existing household without creating another', function (): void {
        $household = Household::factory()->create(['name' => 'Famille Martin']);
        Person::factory()->create(['household_id' => $household->id]);

        $id = app(CreatePerson::class)($this->actor, personInput('Paul', $household->id));

        expect(Person::query()->findOrFail($id)->household_id)->toBe($household->id)
            ->and(Household::query()->count())->toBe(1)
            ->and($household->people()->count())->toBe(2);
    });

    it('refuses an unknown household with a 404 exception, and writes nothing', function (): void {
        expect(fn () => app(CreatePerson::class)($this->actor, personInput('Paul', '00000000-0000-7000-8000-000000000000')))->toThrow(ModelNotFoundException::class)
            ->and(Person::query()->count())->toBe(0)
            ->and(Household::query()->count())->toBe(0);
    });

    it('refuses a person over the wedding limit, and a full household, without writing', function (): void {
        config(['guests.max_people' => 1]);
        app(CreatePerson::class)($this->actor, personInput('Marie'));

        expect(fn () => app(CreatePerson::class)($this->actor, personInput('Paul')))->toThrow(GuestLimitReached::class)
            ->and(Person::query()->count())->toBe(1)
            ->and(Household::query()->count())->toBe(1);

        config(['guests.max_people' => 100, 'guests.max_household_members' => 1]);
        $household = Household::query()->firstOrFail();

        expect(fn () => app(CreatePerson::class)($this->actor, personInput('Paul', $household->id)))->toThrow(HouseholdFull::class)
            ->and(Person::query()->count())->toBe(1);
    });

    it('refuses an account without guests.edit in the Action itself', function (): void {
        $stranger = User::factory()->create();
        $person = Person::factory()->create(['first_name' => 'Marie']);

        expect(fn () => app(CreatePerson::class)($stranger, personInput('Paul')))->toThrow(GrantRefused::class)
            ->and(fn () => app(UpdatePerson::class)($stranger, $person->id, personInput('Piraté')))->toThrow(GrantRefused::class)
            ->and(Person::query()->count())->toBe(1)
            ->and(Person::query()->findOrFail($person->id)->first_name)->toBe('Marie');
    });

    it('updates the name, type and contact of a person but never moves it', function (): void {
        $household = Household::factory()->create();
        $other = Household::factory()->create();
        $person = Person::factory()->create(['household_id' => $household->id]);

        app(UpdatePerson::class)($this->actor, $person->id, new PersonInput('Zoé', 'Bernard', PersonKind::Child, 'z@example.test', null, $other->id));

        $fresh = Person::query()->findOrFail($person->id);

        expect($fresh->first_name)->toBe('Zoé')
            ->and($fresh->last_name)->toBe('Bernard')
            ->and($fresh->kind)->toBe(PersonKind::Child)
            ->and($fresh->email)->toBe('z@example.test')
            ->and($fresh->phone)->toBeNull()
            ->and($fresh->household_id)->toBe($household->id);
    });

    it('never makes wedding_id or household_id assignable', function (): void {
        expect((new Person)->isFillable('wedding_id'))->toBeFalse()
            ->and((new Person)->isFillable('household_id'))->toBeFalse();
    });
});

describe('isolation A/B (S5)', function (): void {
    beforeEach(function (): void {
        $this->withoutVite();
        $this->ab = TenantAB::fresh();
        [$this->householdA, $this->householdB] = $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));
        [$this->personA, $this->personB] = $this->ab->seed(fn (string $label) => Person::factory()->create([
            'first_name' => $label,
            'last_name' => $label,
            'email' => strtolower($label).'@example.test',
            'household_id' => $label === 'A' ? $this->householdA->id : $this->householdB->id,
        ]));
        $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => 'Groupe '.$label]));
        $this->user = $this->ab->inA(fn () => Membership::factory()->create()->user);
    });

    it('reads the person of A, never the person of B', function (): void {
        $this->ab->attackFromA(fn () => app(ShowPerson::class)($this->personA->id));
        $this->ab->attackFromA(fn () => app(ShowPerson::class)($this->personB->id));

        expect($this->ab->inA(fn () => app(ShowPerson::class)($this->personB->id)))->toBeNull()
            ->and($this->ab->inA(fn () => app(ShowPerson::class)($this->personA->id)?->firstName))->toBe('A');
    });

    it('does not update a person of B from A', function (): void {
        $this->ab->assertBlocked(fn () => app(UpdatePerson::class)($this->user, $this->personB->id, personInput('Piraté')), ModelNotFoundException::class);
    });

    it('does not attach a person to a household of B from A', function (): void {
        $this->ab->assertBlocked(fn () => app(CreatePerson::class)($this->user, personInput('Piraté', $this->householdB->id)), ModelNotFoundException::class);
    });

    it('creates in A only', function (): void {
        $this->ab->attackFromA(fn () => Person::query()->findOrFail(app(CreatePerson::class)($this->user, personInput('Nouveau'))));

        expect($this->ab->inA(fn () => Person::query()->count()))->toBe(2)
            ->and($this->ab->inB(fn () => Person::query()->count()))->toBe(1);
    });

    it('answers 404 over HTTP to a write on a person or a household of B, and leaves B intact', function (): void {
        $this->actingAs($this->user);

        // L'adresse de l'attaquant contient l'identifiant de B qu'il a lui-même choisi : `attackOverHttp` le prendrait pour une
        // fuite. On vérifie le 404 et que B est intact.
        $this->put(peopleUrl('alpha', '/'.$this->personB->id), personPayload('Piraté'))->assertNotFound();
        $this->post(peopleUrl('alpha'), personPayload('Piraté', ['household_id' => $this->householdB->id]))->assertNotFound();
        $this->ab->assertBIntact();

        expect($this->ab->inA(fn () => Person::query()->where('first_name', 'Piraté')->count()))->toBe(0)
            ->and($this->ab->inA(fn () => Household::query()->count()))->toBe(1);
    });

    it('opens the panel of B as 404 from A, and never leaks B in the panel of A', function (): void {
        $this->actingAs($this->user);

        $this->get('https://'.config('hosts.app').'/w/alpha/guests?panel=person:'.$this->personB->id)->assertNotFound();

        $page = $this->withHeaders(inertiaHeaders())->get('https://'.config('hosts.app').'/w/alpha/guests?panel=person:'.$this->personA->id)->assertOk()->json();
        unset($page['url']);

        expect($page['props']['person']['firstName'])->toBe('A');
        $this->ab->assertNoLeak($page);
    });
});

describe('routes', function (): void {
    beforeEach(function (): void {
        $this->withoutVite();
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
        $this->household = Household::factory()->create(['name' => 'Famille Martin', 'email' => 'martin@example.test']);
        $this->marie = Person::factory()->create(['first_name' => 'Marie', 'last_name' => 'Martin', 'email' => 'marie@example.test', 'household_id' => $this->household->id]);
        $this->paul = Person::factory()->create(['first_name' => 'Paul', 'household_id' => $this->household->id]);
        $this->ab->actAsA();
        $this->page = fn (string $panel) => $this->actingAs($this->user)->withHeaders(inertiaHeaders())->get('https://'.config('hosts.app').'/w/alpha/guests?panel='.$panel);
    });

    it('opens the sheet of a person with exactly the whitelisted fields, no-store, and only the groups of that person', function (): void {
        $this->ab->inA(function (): void {
            Group::factory()->create(['name' => 'Famille'])->people()->attach($this->marie->id);
            Group::factory()->create(['name' => 'Amis'])->people()->attach($this->paul->id);
        });

        $response = ($this->page)('person:'.$this->marie->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $props = $response->json('props');

        expect(array_keys($props['person']))->toBe(['id', 'firstName', 'lastName', 'kind', 'email', 'phone', 'householdId', 'householdName', 'groups'])
            ->and($props['person']['email'])->toBe('marie@example.test')
            ->and($props['person']['householdName'])->toBe('Famille Martin')
            ->and(collect($props['person']['groups'])->pluck('name')->all())->toBe(['Famille'])
            ->and(json_encode($props['person']))->not->toContain('martin@example.test')
            ->and($props['household'])->toBeNull();
    });

    it('sends neither health data nor diet in the person props', function (): void {
        $props = ($this->page)('person:'.$this->marie->id)->assertOk()->json('props');

        expect(strtolower(json_encode($props['person'])))->not->toContain('allerg')->not->toContain('diet')->not->toContain('health');
    });

    it('sends no person when no panel is open, and none for the new-person panel', function (string $panel): void {
        $props = ($this->page)($panel)->assertOk()->json('props');

        expect($props['person'])->toBeNull()->and($props['personEvents'])->toBeNull()
            ->and(json_encode($props))->not->toContain('marie@example.test');
    })->with(['', 'person', 'household']);

    it('answers 404 for an unknown or malformed person in the panel parameter, never 403', function (string $panel): void {
        $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/guests?panel='.$panel)->assertNotFound();
    })->with(['person:00000000-0000-7000-8000-000000000000', 'person:not-a-uuid']);

    it('opens the sheet read-only for an account without guests.edit', function (): void {
        Gate::define('guests.edit', fn (): bool => false);

        $this->actingAs($this->user)->get('https://'.config('hosts.app').'/w/alpha/guests?panel=person:'.$this->marie->id)->assertOk()
            ->assertInertia(fn ($page) => $page->where('canEdit', false)->where('person.firstName', 'Marie'));
    });

    it('reads the events of the person only, for events.manage', function (): void {
        $this->ab->inA(function (): void {
            $event = Event::factory()->create(['name' => 'Repas']);
            $exception = new EventPersonException;
            $exception->event_id = $event->id;
            $exception->person_id = $this->marie->id;
            $exception->invited = true;
            $exception->save();
            $other = new EventPersonException;
            $other->event_id = $event->id;
            $other->person_id = $this->paul->id;
            $other->invited = true;
            $other->save();
        });

        $events = ($this->page)('person:'.$this->marie->id)->assertOk()->json('props.personEvents');

        expect(array_keys($events['eventIdsByPerson']))->toBe([$this->marie->id])
            ->and($events['events'])->toHaveCount(1)
            ->and($events['exceptions'])->toHaveCount(1)
            ->and($events['exceptions'][0]['personId'])->toBe($this->marie->id)
            ->and(json_encode($events))->not->toContain($this->paul->id);
    });

    it('sends no events without events.manage, and none for a person without household', function (): void {
        $alone = $this->ab->inA(fn () => Person::factory()->create(['first_name' => 'Seul', 'household_id' => null]));

        expect(($this->page)('person:'.$alone->id)->assertOk()->json('props.personEvents'))->toBeNull()
            ->and(($this->page)('person:'.$alone->id)->json('props.person.householdId'))->toBeNull();

        Gate::define('events.manage', fn (): bool => false);

        expect(($this->page)('person:'.$this->marie->id)->assertOk()->json('props.personEvents'))->toBeNull();
    });

    it('creates a person with a household of one and opens its sheet', function (): void {
        $response = $this->actingAs($this->user)->post(peopleUrl('alpha'), personPayload('Léa'));
        $created = $this->ab->inA(fn () => Person::query()->where('first_name', 'Léa')->firstOrFail());

        $response->assertRedirect('https://'.config('hosts.app').'/w/alpha/guests?panel=person%3A'.$created->id);
        expect($this->ab->inA(fn () => $created->household?->name))->toBe('Léa Martin')
            ->and($this->ab->inA(fn () => Household::query()->count()))->toBe(2);
    });

    it('attaches the new person to an existing household of the wedding', function (): void {
        $this->actingAs($this->user)->post(peopleUrl('alpha'), personPayload('Léa', ['household_id' => $this->household->id]))->assertRedirect();

        expect($this->ab->inA(fn () => $this->household->people()->count()))->toBe(3)
            ->and($this->ab->inA(fn () => Household::query()->count()))->toBe(1);
    });

    it('updates a person and reopens its sheet', function (): void {
        $this->actingAs($this->user)->put(peopleUrl('alpha', '/'.$this->marie->id), personPayload('Marie-Anne', ['kind' => 'child', 'email' => null]))
            ->assertRedirect('https://'.config('hosts.app').'/w/alpha/guests?panel=person%3A'.$this->marie->id);

        $this->ab->actAsA();
        $fresh = Person::query()->findOrFail($this->marie->id);

        expect($fresh->first_name)->toBe('Marie-Anne')->and($fresh->kind)->toBe(PersonKind::Child)->and($fresh->email)->toBeNull()
            ->and($fresh->household_id)->toBe($this->household->id);
    });

    it('validates the fields and writes nothing', function (array $change, string $field): void {
        $this->actingAs($this->user)->post(peopleUrl('alpha'), personPayload('Léa', $change))->assertSessionHasErrors($field);
        $this->actingAs($this->user)->put(peopleUrl('alpha', '/'.$this->marie->id), personPayload('Léa', $change))->assertSessionHasErrors($field);

        $this->ab->actAsA();

        expect(Person::query()->where('first_name', 'Léa')->count())->toBe(0)->and(Household::query()->count())->toBe(1);
    })->with([
        'blank first name' => [['first_name' => ''], 'first_name'],
        'email' => [['email' => 'not an email'], 'email'],
        'phone with letters' => [['phone' => 'call me maybe'], 'phone'],
        'kind' => [['kind' => 'senior'], 'kind'],
        'household id not a uuid' => [['household_id' => 'not-a-uuid'], 'household_id'],
    ]);

    it('reports the wedding and household limits as validation errors', function (): void {
        config(['guests.max_people' => 2]);
        $this->actingAs($this->user)->post(peopleUrl('alpha'), personPayload('Léa'))->assertSessionHasErrors('first_name');

        config(['guests.max_people' => 100, 'guests.max_household_members' => 2]);
        $this->actingAs($this->user)->post(peopleUrl('alpha'), personPayload('Léa', ['household_id' => $this->household->id]))->assertSessionHasErrors('household_id');

        expect($this->ab->inA(fn () => Person::query()->count()))->toBe(2);
    });

    it('ignores wedding_id, household_id on update and health fields sent by the client', function (): void {
        $other = $this->ab->inA(fn () => Household::factory()->create());

        $this->actingAs($this->user)->put(peopleUrl('alpha', '/'.$this->marie->id), personPayload('Marie') + ['wedding_id' => '00000000-0000-7000-8000-000000000000', 'allergies' => 'arachides'] + ['household_id' => $other->id])->assertRedirect();

        $this->ab->actAsA();
        $fresh = Person::query()->findOrFail($this->marie->id);

        expect($fresh->household_id)->toBe($this->household->id)
            ->and($fresh->wedding_id)->toBe($this->ab->a->id)
            ->and(array_key_exists('allergies', $fresh->getAttributes()))->toBeFalse();
    });

    it('carries can:guests.edit and the write throttle on both write routes', function (): void {
        $routes = app('router')->getRoutes();

        foreach (['store', 'update'] as $method) {
            $route = $routes->getByAction(PersonController::class.'@'.$method);

            expect($route?->gatherMiddleware())->toContain('can:guests.edit')->toContain('throttle:guests-write');
        }

        expect($routes->getByName('wedding.guests')?->gatherMiddleware())->toContain('can:guests.view');
    });

    it('refuses every write with 403 without guests.edit', function (): void {
        Gate::define('guests.edit', fn (): bool => false);

        $this->actingAs($this->user)->post(peopleUrl('alpha'), personPayload('Léa'))->assertForbidden();
        $this->actingAs($this->user)->put(peopleUrl('alpha', '/'.$this->marie->id), personPayload('Léa'))->assertForbidden();

        $this->ab->actAsA();

        expect(Person::query()->count())->toBe(2)->and(Person::query()->where('first_name', 'Léa')->count())->toBe(0);
    });

    it('answers 404 to an account without membership, even when the gate is open', function (): void {
        // Le middleware du mariage refuse avant la route et l'Action (404, jamais 403).
        Gate::define('guests.edit', fn (): bool => true);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->post(peopleUrl('alpha'), personPayload('Léa'))->assertNotFound();
    });

    it('is hidden from a visitor, and does not route a malformed person identifier', function (): void {
        $this->post(peopleUrl('alpha'), personPayload('Léa'))->assertRedirect();
        $this->actingAs($this->user)->put(peopleUrl('alpha', '/not-a-uuid'), personPayload('Léa'))->assertNotFound();
    });

    it('sets and clears an exception from the sheet of a person, and comes back to it', function (): void {
        $event = $this->ab->inA(fn () => Event::factory()->create(['name' => 'Repas']));
        $url = 'https://'.config('hosts.app').'/w/alpha/events/'.$event->id.'/people/'.$this->marie->id;
        $back = 'https://'.config('hosts.app').'/w/alpha/guests?panel=person%3A'.$this->marie->id;

        $this->actingAs($this->user)->put($url, ['invited' => true, 'person_panel' => true])->assertRedirect($back);
        $this->actingAs($this->user)->delete($url, ['person_panel' => true])->assertRedirect($back);
    });
});
