<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\DeleteHousehold;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24b : le panneau d'un foyer (lecture) et les écritures (créer, modifier, supprimer). Mariage du contexte seulement
 * (S5, A/B) ; lecture `guests.view`, écriture `guests.edit` (S9) ; plafond de personnes par mariage (m58).
 */

function guestsPageUrl(string $slug, string $query = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests'.$query;
}

function householdsUrl(string $slug, string $path = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.'/guests/households'.$path;
}

function memberRow(string $first, string $kind = 'adult', ?string $id = null, ?string $email = null, ?string $phone = null): array
{
    return ['id' => $id, 'first_name' => $first, 'last_name' => 'Martin', 'kind' => $kind, 'email' => $email, 'phone' => $phone];
}

/** @param list<array<string, mixed>> $members */
function householdPayload(array $members, string $name = 'Famille Martin', array $seen = []): array
{
    return ['name' => $name, 'email' => 'martin@example.test', 'phone' => '+41 79 123 45 67', 'seen_ids' => $seen, 'members' => $members];
}

function inputOf(string $name, string ...$firsts): HouseholdInput
{
    return new HouseholdInput($name, null, null, array_map(fn (string $first) => new HouseholdMemberInput(null, $first, 'Martin', PersonKind::Adult, null, null), array_values($firsts)));
}

describe('actions', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
    });

    it('creates a household with its members in the current wedding', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', 'm@example.test', '+41 79 000 00 00', [
            new HouseholdMemberInput(null, 'Marie', 'Martin', PersonKind::Adult, 'marie@example.test', null),
            new HouseholdMemberInput(null, 'Zoé', 'Martin', PersonKind::Child, null, null),
        ]), $this->user);

        $household = Household::query()->findOrFail($id);

        expect($household->name)->toBe('Famille Martin')
            ->and($household->people()->orderBy('first_name')->get()->map(fn (Person $p) => [$p->first_name, $p->kind])->all())
            ->toBe([['Marie', PersonKind::Adult], ['Zoé', PersonKind::Child]]);
    });

    it('updates the contact, edits a member, adds one and removes another', function (): void {
        $id = app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul'), $this->user);
        [$marie, $paul] = Household::query()->findOrFail($id)->people()->orderBy('first_name')->get()->all();

        app(UpdateHousehold::class)(User::factory()->make(), $id, new HouseholdInput('Famille Martin-Bernard', 'new@example.test', null, [
            new HouseholdMemberInput($marie->id, 'Marie', 'Bernard', PersonKind::Adult, null, null),
            new HouseholdMemberInput(null, 'Zoé', 'Martin', PersonKind::Child, null, null),
        ], [$marie->id, $paul->id]));

        $household = Household::query()->findOrFail($id);
        $names = $household->people()->orderBy('first_name')->get()->map(fn (Person $p) => $p->first_name.' '.$p->last_name)->all();

        expect($household->name)->toBe('Famille Martin-Bernard')
            ->and($household->email)->toBe('new@example.test')
            ->and($names)->toBe(['Marie Bernard', 'Zoé Martin'])
            ->and(Person::query()->withTrashed()->findOrFail($paul->id)->trashed())->toBeTrue()
            ->and(Person::query()->findOrFail($marie->id)->id)->toBe($marie->id);
    });

    it('refuses a member that is not in the household, even from the same wedding', function (): void {
        $first = app(CreateHousehold::class)(inputOf('Famille Un', 'Marie'), $this->user);
        $second = app(CreateHousehold::class)(inputOf('Famille Deux', 'Hugo'), $this->user);
        $hugo = Household::query()->findOrFail($second)->people()->firstOrFail();

        expect(fn () => app(UpdateHousehold::class)(User::factory()->make(), $first, new HouseholdInput('Famille Un', null, null, [
            new HouseholdMemberInput($hugo->id, 'Hugo', 'Martin', PersonKind::Adult, null, null),
        ])))->toThrow(ModelNotFoundException::class);

        expect(Person::query()->findOrFail($hugo->id)->household_id)->toBe($second);
    });

    it('deletes the household and its members softly, and audits without any personal data', function (): void {
        $user = Membership::factory()->create()->user;
        $id = app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul'), $this->user);

        app(DeleteHousehold::class)($user, $id);

        $event = AuditEvent::query()->firstOrFail();

        expect(Household::query()->find($id))->toBeNull()
            ->and(Household::query()->withTrashed()->find($id)?->trashed())->toBeTrue()
            ->and(Person::query()->count())->toBe(0)
            ->and(Person::query()->withTrashed()->count())->toBe(2)
            ->and($event->action)->toBe(AuditAction::HouseholdDeleted)
            ->and($event->meta)->toBe(['members' => 2])
            ->and($event->subject_type)->toBe('household');
    });

    it('never sets wedding_id or household_id from the input (mass assignment)', function (): void {
        expect((new Household)->isFillable('wedding_id'))->toBeFalse()
            ->and((new Person)->isFillable('wedding_id'))->toBeFalse()
            ->and((new Person)->isFillable('household_id'))->toBeFalse();
    });
});

describe('guest limit (m58)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
        $this->user = Membership::factory()->create()->user;
        config(['guests.max_people' => 4]);
    });

    it('counts the slots left, never below zero', function (): void {
        app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul', 'Zoé'), $this->user);

        expect(app(CountRemainingGuestSlots::class)())->toBe(1);

        config(['guests.max_people' => 2]);

        expect(app(CountRemainingGuestSlots::class)())->toBe(0);
    });

    it('refuses a household that would go over the limit, and writes nothing', function (): void {
        app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul', 'Zoé'), $this->user);

        expect(fn () => app(CreateHousehold::class)(inputOf('Famille Bernard', 'Hugo', 'Léa'), $this->user))->toThrow(GuestLimitReached::class)
            ->and(Household::query()->count())->toBe(1)
            ->and(Person::query()->count())->toBe(3);
    });

    it('accepts a household that exactly fills the limit', function (): void {
        app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul', 'Zoé', 'Léa'), $this->user);

        expect(Person::query()->count())->toBe(4);
    });

    it('applies the limit to the balance of an update: replacing is fine, growing past it is not', function (): void {
        $id = app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul', 'Zoé', 'Léa'), $this->user);

        $before = Household::query()->findOrFail($id)->people()->pluck('id')->all();
        $replacement = inputOf('Famille Martin', 'Un', 'Deux', 'Trois', 'Quatre');

        app(UpdateHousehold::class)(User::factory()->make(), $id, new HouseholdInput($replacement->name, null, null, $replacement->members, $before));

        expect(Person::query()->count())->toBe(4);

        $existing = Household::query()->findOrFail($id)->people()->get();
        $grow = new HouseholdInput('Famille Martin', null, null, [
            ...$existing->map(fn (Person $p) => new HouseholdMemberInput($p->id, $p->first_name, 'Martin', PersonKind::Adult, null, null))->all(),
            new HouseholdMemberInput(null, 'Cinq', 'Martin', PersonKind::Adult, null, null),
        ]);

        expect(fn () => app(UpdateHousehold::class)(User::factory()->make(), $id, $grow))->toThrow(GuestLimitReached::class)
            ->and(Person::query()->count())->toBe(4);
    });

    it('does not count deleted people', function (): void {
        $id = app(CreateHousehold::class)(inputOf('Famille Martin', 'Marie', 'Paul', 'Zoé', 'Léa'), $this->user);
        app(DeleteHousehold::class)(Membership::factory()->create()->user, $id);

        app(CreateHousehold::class)(inputOf('Famille Bernard', 'Hugo'), $this->user);

        expect(Person::query()->count())->toBe(1);
    });
});

describe('isolation A/B on writes (S5)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        [$this->householdA, $this->householdB] = $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label, 'email' => strtolower($label).'@example.test']));
        [$this->personA, $this->personB] = $this->ab->seed(fn (string $label) => Person::factory()->create([
            'first_name' => $label,
            'last_name' => $label,
            'household_id' => $label === 'A' ? $this->householdA->id : $this->householdB->id,
        ]));
        $this->user = $this->ab->inA(fn () => Membership::factory()->create()->user);
    });

    it('creates only in A, and B stays intact', function (): void {
        $this->ab->attackFromA(fn () => Household::query()->findOrFail(app(CreateHousehold::class)(inputOf('Nouveau', 'Marie'), $this->user)));

        expect($this->ab->inA(fn () => Household::query()->count()))->toBe(2)
            ->and($this->ab->inB(fn () => Household::query()->count()))->toBe(1);
    });

    it('does not update a household of B from A', function (): void {
        $this->ab->assertBlocked(
            fn () => app(UpdateHousehold::class)(User::factory()->make(), $this->householdB->id, new HouseholdInput('Piraté', null, null, [new HouseholdMemberInput(null, 'X', 'Y', PersonKind::Adult, null, null)])),
            ModelNotFoundException::class,
        );
    });

    it('does not move or edit a person of B through a household of A', function (): void {
        $this->ab->assertBlocked(
            fn () => app(UpdateHousehold::class)(User::factory()->make(), $this->householdA->id, new HouseholdInput('A', null, null, [new HouseholdMemberInput($this->personB->id, 'Piraté', 'Piraté', PersonKind::Adult, null, null)])),
            ModelNotFoundException::class,
        );
    });

    it('does not delete a household of B from A', function (): void {
        $user = $this->ab->inA(fn () => Membership::factory()->create()->user);

        $this->ab->assertBlocked(fn () => app(DeleteHousehold::class)($user, $this->householdB->id), ModelNotFoundException::class);
    });

    it('answers 404 over HTTP to a write on a household of B, and leaves B intact', function (): void {
        $user = $this->ab->inA(fn () => Membership::factory()->create()->user);
        $this->actingAs($user);

        // L'adresse de l'attaquant contient l'identifiant de B qu'il a lui-même choisi : `attackOverHttp` le prendrait pour une
        // fuite. On vérifie le 404 et que B est intact.
        $this->put(householdsUrl('alpha', '/'.$this->householdB->id), householdPayload([memberRow('X')]))->assertNotFound();
        $this->delete(householdsUrl('alpha', '/'.$this->householdB->id))->assertNotFound();
        $this->ab->assertBIntact();
    });

    it('refuses a member id of B over HTTP, without confirming it exists', function (): void {
        $user = $this->ab->inA(fn () => Membership::factory()->create()->user);
        $this->actingAs($user);

        // La requête de l'attaquant contient l'identifiant de B qu'il a lui-même choisi : `attackOverHttp` le prendrait pour
        // une fuite. On vérifie donc la réponse (rejet de validation, sans rien confirmer) et que B est intact.
        $this->put(householdsUrl('alpha', '/'.$this->householdA->id), householdPayload([memberRow('Piraté', id: $this->personB->id)]))->assertSessionHasErrors('members.0.id');
        $this->post(householdsUrl('alpha'), householdPayload([memberRow('Piraté', id: $this->personB->id)]))->assertSessionHasErrors('members.0.id');
        $this->ab->assertBIntact();

        expect($this->ab->inA(fn () => Person::query()->where('first_name', 'Piraté')->count()))->toBe(0);
    });

    it('opens the panel of B as 404 from A, and never leaks B in the panel of A', function (): void {
        $user = $this->ab->inA(fn () => Membership::factory()->create()->user);
        $this->actingAs($user);
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))];

        $this->get(guestsPageUrl('alpha', '?panel=household:'.$this->householdB->id))->assertNotFound();

        $page = $this->withHeaders($headers)->get(guestsPageUrl('alpha', '?panel=household:'.$this->householdA->id))->assertOk()->json();
        unset($page['url']);

        expect($page['props']['household']['name'])->toBe('A');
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
        $this->marie = Person::factory()->create(['first_name' => 'Marie', 'household_id' => $this->household->id]);
        $this->ab->actAsA();
    });

    it('opens the household sheet with its contact through the panel parameter, only for the requested household', function (): void {
        $props = $this->actingAs($this->user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get(guestsPageUrl('alpha', '?panel=household:'.$this->household->id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('props');

        expect($props['household']['email'])->toBe('martin@example.test')
            ->and($props['household']['members'][0]['firstName'])->toBe('Marie')
            ->and(array_keys($props['household']))->toBe(['id', 'name', 'email', 'phone', 'address', 'members'])
            ->and($props['canEdit'])->toBeTrue();
    });

    it('lists the groups of each member, never those of another member or another wedding', function (): void {
        $paul = $this->ab->inA(fn () => Person::factory()->create(['first_name' => 'Paul', 'household_id' => $this->household->id]));
        $this->ab->inA(function () use ($paul): void {
            $family = Group::factory()->create(['name' => 'Famille']);
            $friends = Group::factory()->create(['name' => 'Amis']);
            $family->people()->attach($this->marie->id);
            $friends->people()->attach($paul->id);
        });
        $this->ab->inB(fn () => Group::factory()->create(['name' => 'Secret B']));

        $props = $this->actingAs($this->user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get(guestsPageUrl('alpha', '?panel=household:'.$this->household->id))->assertOk()->json('props');

        $groupsOf = collect($props['household']['members'])->mapWithKeys(fn (array $member) => [$member['firstName'] => collect($member['groups'])->pluck('name')->all()]);

        expect($groupsOf->all())->toEqual([$this->marie->first_name => ['Famille'], 'Paul' => ['Amis']])
            ->and(array_keys($props['household']['members'][0]['groups'][0]))->toBe(['id', 'name'])
            ->and(json_encode($props))->not->toContain('Secret B');
    });

    it('sends no contact when no panel is open', function (): void {
        $props = $this->actingAs($this->user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/'))])
            ->get(guestsPageUrl('alpha'))->assertOk()->json('props');

        expect($props['household'])->toBeNull()
            ->and(json_encode($props))->not->toContain('martin@example.test');
    });

    it('answers 404 for an unknown or malformed household in the panel parameter, never 403', function (string $panel): void {
        $this->actingAs($this->user)->get(guestsPageUrl('alpha', '?panel='.$panel))->assertNotFound();
    })->with(['household:00000000-0000-7000-8000-000000000000', 'household:not-a-uuid']);

    it('ignores an unrelated or new-household panel on the server side', function (string $panel): void {
        $this->actingAs($this->user)->get(guestsPageUrl('alpha', '?panel='.$panel))->assertOk();
    })->with(['household', 'other:whatever']);

    it('creates a household and opens its panel', function (): void {
        $response = $this->actingAs($this->user)->post(householdsUrl('alpha'), householdPayload([memberRow('Paul'), memberRow('Zoé', 'child')]));
        $created = $this->ab->inA(fn () => Household::query()->where('name', 'Famille Martin')->latest('id')->firstOrFail());

        $response->assertRedirect(guestsPageUrl('alpha', '?panel=household%3A'.$created->id));
        expect($this->ab->inA(fn () => $created->people()->count()))->toBe(2);
    });

    it('updates a household and its members', function (): void {
        $this->actingAs($this->user)->put(householdsUrl('alpha', '/'.$this->household->id), householdPayload([memberRow('Marie', id: $this->marie->id), memberRow('Hugo')], 'Famille Bernard'))
            ->assertRedirect(guestsPageUrl('alpha', '?panel=household%3A'.$this->household->id));

        $this->ab->actAsA();

        expect(Household::query()->findOrFail($this->household->id)->name)->toBe('Famille Bernard')
            ->and($this->household->people()->count())->toBe(2);
    });

    it('deletes a household and closes the panel', function (): void {
        $this->actingAs($this->user)->delete(householdsUrl('alpha', '/'.$this->household->id))->assertRedirect(guestsPageUrl('alpha'));

        $this->ab->actAsA();

        expect(Household::query()->count())->toBe(0);
    });

    it('validates the contact format and the members', function (array $change, string $field): void {
        $payload = array_replace_recursive(householdPayload([memberRow('Marie')]), $change);

        $this->actingAs($this->user)->post(householdsUrl('alpha'), $payload)->assertSessionHasErrors($field);
        $this->ab->actAsA();

        expect(Household::query()->where('name', '!=', 'Famille Martin')->count())->toBe(0)->and(Household::query()->count())->toBe(1);
    })->with([
        'email' => [['email' => 'not an email'], 'email'],
        'phone with letters' => [['phone' => 'call me maybe'], 'phone'],
        'member email' => [['members' => [['email' => 'nope']]], 'members.0.email'],
        'member phone' => [['members' => [['phone' => '<script>']]], 'members.0.phone'],
        'member kind' => [['members' => [['kind' => 'senior']]], 'members.0.kind'],
        'blank name' => [['name' => ''], 'name'],
        'blank first name' => [['members' => [['first_name' => '']]], 'members.0.first_name'],
    ]);

    it('requires at least one member and refuses more than the household maximum', function (): void {
        $this->actingAs($this->user)->post(householdsUrl('alpha'), householdPayload([]))->assertSessionHasErrors('members');

        config(['guests.max_household_members' => 2]);

        $this->actingAs($this->user)->post(householdsUrl('alpha'), householdPayload([memberRow('A'), memberRow('B'), memberRow('C')]))->assertSessionHasErrors('members');
    });

    it('reports the wedding guest limit as a validation error', function (): void {
        config(['guests.max_people' => 1]);

        $this->actingAs($this->user)->post(householdsUrl('alpha'), householdPayload([memberRow('Paul')]))->assertSessionHasErrors('members');
    });

    it('ignores wedding_id, household_id and health fields sent by the client', function (): void {
        $this->actingAs($this->user)->post(householdsUrl('alpha'), householdPayload([memberRow('Paul') + ['wedding_id' => '00000000-0000-7000-8000-000000000000', 'household_id' => $this->household->id, 'allergies' => 'arachides']])
            + ['wedding_id' => '00000000-0000-7000-8000-000000000000'])->assertRedirect();

        $this->ab->actAsA();
        $paul = Person::query()->where('first_name', 'Paul')->firstOrFail();

        expect($paul->household_id)->not->toBe($this->household->id)
            ->and(DB::table('people')->where('first_name', 'Paul')->value('wedding_id'))->toBe($paul->wedding_id)
            ->and(array_key_exists('allergies', $paul->getAttributes()))->toBeFalse();
    });

    it('carries can:guests.edit on every write route, and keeps can:guests.view on the read route', function (): void {
        $routes = app('router')->getRoutes();

        foreach (['wedding.households.store', 'wedding.households.update', 'wedding.households.destroy'] as $name) {
            expect($routes->getByName($name)?->gatherMiddleware())->toContain('can:guests.edit');
        }

        expect($routes->getByName('wedding.guests')?->gatherMiddleware())->toContain('can:guests.view');
    });

    it('refuses every write with 403 without guests.edit, while the sheet stays readable', function (): void {
        Gate::define('guests.edit', fn (): bool => false);

        $this->actingAs($this->user)->post(householdsUrl('alpha'), householdPayload([memberRow('Paul')]))->assertForbidden();
        $this->actingAs($this->user)->put(householdsUrl('alpha', '/'.$this->household->id), householdPayload([memberRow('Paul')]))->assertForbidden();
        $this->actingAs($this->user)->delete(householdsUrl('alpha', '/'.$this->household->id))->assertForbidden();
        $this->actingAs($this->user)->get(guestsPageUrl('alpha', '?panel=household:'.$this->household->id))->assertOk()
            ->assertInertia(fn ($page) => $page->where('canEdit', false)->where('household.name', 'Famille Martin'));

        $this->ab->actAsA();

        expect(Household::query()->count())->toBe(1)->and(Person::query()->count())->toBe(1);
    });

    it('is hidden from a visitor and from an account without membership', function (): void {
        $this->post(householdsUrl('alpha'), householdPayload([memberRow('Paul')]))->assertRedirect();
        $this->actingAs(User::factory()->create())->delete(householdsUrl('alpha', '/'.$this->household->id))->assertNotFound();
    });

    it('does not route a malformed household identifier', function (): void {
        $this->actingAs($this->user)->delete(householdsUrl('alpha', '/not-a-uuid'))->assertNotFound();
    });
});
