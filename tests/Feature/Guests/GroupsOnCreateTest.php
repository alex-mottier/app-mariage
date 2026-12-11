<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Internal\AuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\HouseholdCreation;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Data\PersonInput;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 24f : les groupes se choisissent dès la création d'une personne (fiche « Nouvel invité ») ou d'un foyer. Création et
 * ajout dans la même transaction, par `AddPeopleToGroup` et ses contrôles (S9) ; un groupe refusé ou d'un autre mariage
 * annule tout (S5, aucune personne ni foyer orphelin).
 */

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->seed(fn (string $label) => Group::factory()->create(['name' => $label]));
    $this->groupB = $this->ab->inB(fn () => Group::query()->firstOrFail());

    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->family = Group::factory()->create(['name' => 'Famille']);
    $this->friends = Group::factory()->create(['name' => 'Amis']);
    $this->ab->actAsA();

    $this->person = fn (array $groupIds, string $first = 'Marie'): PersonInput => new PersonInput($first, 'Martin', PersonKind::Adult, null, null, null, $groupIds);
    $this->member = fn (string $first, array $groupIds = [], array $newGroups = []): HouseholdMemberInput => new HouseholdMemberInput(null, $first, 'Martin', PersonKind::Adult, null, null, $groupIds, $newGroups);
    $this->newGroupPerson = fn (array $newGroups, array $groupIds = []): PersonInput => new PersonInput('Marie', 'Martin', PersonKind::Adult, null, null, null, $groupIds, $newGroups);
    $this->grantBearing = function (): Membership {
        $this->ab->inA(fn () => Grant::factory()->forGroup($this->family)->permission(Permission::BudgetView)->create());

        return $this->ab->inA(function () {
            $membership = Membership::factory()->coOrganizer()->create(['person_id' => Person::factory()->create()->id]);
            Grant::factory()->forPerson(Person::query()->findOrFail($membership->person_id))->permission(Permission::BudgetView)->create();

            return $membership;
        });
    };
});

describe('actions', function (): void {
    it('adds a new person to the chosen groups with its creation', function (): void {
        $id = app(CreatePerson::class)($this->user, ($this->person)([$this->family->id, $this->friends->id]));

        expect(Group::query()->whereHas('people', fn ($q) => $q->whereKey($id))->pluck('name')->sort()->values()->all())->toBe(['Amis', 'Famille'])
            ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberAdded)->count())->toBe(2);
    });

    it('creates a person without any group as before', function (): void {
        $id = app(CreatePerson::class)($this->user, ($this->person)([]));

        expect(Group::query()->whereHas('people', fn ($q) => $q->whereKey($id))->count())->toBe(0);
    });

    it('creates nothing when the group belongs to another wedding (S5)', function (): void {
        expect(fn () => app(CreatePerson::class)($this->user, ($this->person)([$this->family->id, $this->groupB->id])))->toThrow(ModelNotFoundException::class)
            ->and(Person::query()->count())->toBe(0)
            ->and(Household::query()->count())->toBe(0)
            ->and($this->family->people()->count())->toBe(0)
            ->and($this->ab->inB(fn () => $this->groupB->people()->count()))->toBe(0);
    });

    it('refuses a grant-bearing group without team.manage: no person, no household, refusal still logged (S9, m45)', function (): void {
        $actor = ($this->grantBearing)()->user;
        [$people, $households] = [Person::query()->count(), Household::query()->count()];

        expect(fn () => app(CreatePerson::class)($actor, ($this->person)([$this->friends->id, $this->family->id])))->toThrow(GrantRefused::class)
            ->and(Person::query()->count())->toBe($people)
            ->and(Household::query()->count())->toBe($households)
            ->and($this->friends->people()->count())->toBe(0)
            ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberAdded)->count())->toBe(0)
            ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberRefused)->get()->map(fn ($e) => $e->meta)->all())->toBe([['rule' => 'not_allowed']]);
    });

    it('creates a household with a group per new member, all or nothing', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)('Marie', [$this->family->id]), ($this->member)('Paul', [$this->family->id, $this->friends->id]), ($this->member)('Zoé')]), $this->user);

        expect(Household::query()->findOrFail($id)->people()->count())->toBe(3)
            ->and($this->family->people()->count())->toBe(2)
            ->and($this->friends->people()->count())->toBe(1);

        expect(fn () => app(CreateHousehold::class)(new HouseholdInput('Famille B', null, null, [($this->member)('Hugo', [$this->friends->id]), ($this->member)('Léa', [$this->groupB->id])]), $this->user))->toThrow(ModelNotFoundException::class)
            ->and(Household::query()->count())->toBe(1)
            ->and(Person::query()->count())->toBe(3)
            ->and($this->friends->people()->count())->toBe(1);
    });

    it('needs an actor to add a household member to a group (internal path)', function (): void {
        expect(fn () => app(HouseholdCreation::class)(new HouseholdInput('F', null, null, [($this->member)('Marie', [$this->family->id])])))->toThrow(InvalidArgumentException::class)
            ->and(Household::query()->count())->toBe(0);
    });

    it('refuses a household with a grant-bearing group for the whole household', function (): void {
        $actor = ($this->grantBearing)()->user;
        [$people, $households] = [Person::query()->count(), Household::query()->count()];

        expect(fn () => app(CreateHousehold::class)(new HouseholdInput('F', null, null, [($this->member)('Marie', [$this->friends->id]), ($this->member)('Paul', [$this->family->id])]), $actor))->toThrow(GrantRefused::class)
            ->and(Household::query()->count())->toBe($households)
            ->and(Person::query()->count())->toBe($people)
            ->and(AuditEvent::query()->where('action', AuditAction::GroupMemberRefused)->count())->toBe(1);
    });

    it('adds a member created while updating a household, and leaves the groups of existing members alone', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)('Marie')]), $this->user);
        $marie = Household::query()->findOrFail($id)->people()->firstOrFail();

        app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Famille Martin', null, null, [
            new HouseholdMemberInput($marie->id, 'Marie', 'Martin', PersonKind::Adult, null, null, [$this->friends->id]),
            ($this->member)('Paul', [$this->family->id]),
        ], [$marie->id]));

        $paul = Person::query()->where('first_name', 'Paul')->firstOrFail();

        expect($this->family->people()->pluck('people.id')->all())->toBe([$paul->id])
            ->and($this->friends->people()->count())->toBe(0);
    });

    it('rolls a household update back when a new member group is refused', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)('Marie')]), $this->user);
        $marie = Household::query()->findOrFail($id)->people()->firstOrFail();

        expect(fn () => app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Renommé', null, null, [
            new HouseholdMemberInput($marie->id, 'Marie', 'Martin', PersonKind::Adult, null, null),
            ($this->member)('Paul', [$this->groupB->id]),
        ], [$marie->id])))->toThrow(ModelNotFoundException::class)
            ->and(Household::query()->findOrFail($id)->name)->toBe('Famille Martin')
            ->and(Person::query()->count())->toBe(1);
    });
});

describe('over HTTP', function (): void {
    $url = fn (string $path): string => 'https://'.config('hosts.app').'/w/alpha/guests'.$path;
    $personBody = fn (array $change = []): array => array_replace(['first_name' => 'Marie', 'last_name' => 'Martin', 'kind' => 'adult'], $change);

    it('adds a guest with its groups from the form', function () use ($url, $personBody): void {
        $this->actingAs($this->user)
            ->post($url('/people'), $personBody(['group_ids' => [$this->family->id, $this->friends->id]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect($this->ab->inA(fn () => $this->family->people()->count() + $this->friends->people()->count()))->toBe(2);
    });

    it('answers a group of another wedding with 404 and writes nothing (S5)', function () use ($url, $personBody): void {
        $this->actingAs($this->user)->post($url('/people'), $personBody(['group_ids' => [$this->groupB->id]]))->assertNotFound();

        expect($this->ab->inA(fn () => Person::query()->count()))->toBe(0)
            ->and($this->ab->inB(fn () => $this->groupB->people()->count()))->toBe(0);
    });

    it('shows the group refusal as a field error and writes nothing', function () use ($url, $personBody): void {
        $actor = ($this->grantBearing)()->user;
        $before = $this->ab->inA(fn () => Person::query()->count());

        $this->actingAs($actor)
            ->post($url('/people'), $personBody(['group_ids' => [$this->family->id]]))
            ->assertSessionHasErrors(['group_ids' => __('guests.group.not_allowed')]);

        expect($this->ab->inA(fn () => Person::query()->count()))->toBe($before);
    });

    it('validates the group list', function () use ($url, $personBody): void {
        $this->actingAs($this->user)->post($url('/people'), $personBody(['group_ids' => ['nope']]))->assertSessionHasErrors('group_ids.0');
        $this->actingAs($this->user)->post($url('/people'), $personBody(['group_ids' => [$this->family->id, strtoupper($this->family->id)]]))->assertSessionHasErrors();

        expect($this->ab->inA(fn () => Person::query()->count()))->toBe(0);
    });

    it('creates a household with its members groups and refuses a foreign group with 404', function () use ($url): void {
        $body = fn (array $groupIds): array => ['name' => 'Famille Martin', 'members' => [['first_name' => 'Marie', 'kind' => 'adult', 'group_ids' => $groupIds]]];

        $this->actingAs($this->user)->post($url('/households'), $body([$this->groupB->id]))->assertNotFound();

        expect($this->ab->inA(fn () => Household::query()->count()))->toBe(0);

        $this->actingAs($this->user)->post($url('/households'), $body([$this->family->id]))->assertSessionHasNoErrors();

        expect($this->ab->inA(fn () => Household::query()->count()))->toBe(1)
            ->and($this->ab->inA(fn () => $this->family->people()->count()))->toBe(1);
    });

    it('shows a household group refusal on the members field', function () use ($url): void {
        $actor = ($this->grantBearing)()->user;
        $before = $this->ab->inA(fn () => Household::query()->count());

        $this->actingAs($actor)
            ->post($url('/households'), ['name' => 'F', 'members' => [['first_name' => 'Marie', 'kind' => 'adult', 'group_ids' => [$this->family->id]]]])
            ->assertSessionHasErrors(['members' => __('guests.group.not_allowed')]);

        expect($this->ab->inA(fn () => Household::query()->count()))->toBe($before);
    });
});

describe('new groups with the creation (the same control as the sheet)', function (): void {
    it('creates the group with the person, with no right and no event', function (): void {
        $id = app(CreatePerson::class)($this->user, ($this->newGroupPerson)(['  Cousins   de Lyon '], [$this->family->id]));
        $created = Group::query()->where('name', 'Cousins de Lyon')->firstOrFail();

        expect($created->people()->pluck('people.id')->all())->toBe([$id])
            ->and($this->family->people()->pluck('people.id')->all())->toBe([$id])
            ->and(Grant::query()->where('group_id', $created->id)->count())->toBe(0);
    });

    it('creates a name chosen for several household members once, whatever its case', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [
            ($this->member)('Marie', [], ['Cousins']),
            ($this->member)('Paul', [], ['cousins ', 'Voisins']),
        ]), $this->user);

        expect(Group::query()->whereIn('name', ['Cousins', 'cousins', 'Voisins'])->count())->toBe(2)
            ->and(Group::query()->where('name', 'Cousins')->firstOrFail()->people()->count())->toBe(2)
            ->and(Household::query()->findOrFail($id)->people()->count())->toBe(2);
    });

    it('refuses a name already taken, whatever its case, and rolls back the person, the household and the other groups', function (): void {
        [$people, $households, $groups] = [Person::query()->count(), Household::query()->count(), Group::query()->count()];

        expect(fn () => app(CreatePerson::class)($this->user, ($this->newGroupPerson)(['Nouveaux', 'famille'])))->toThrow(GroupRefused::class)
            ->and(Person::query()->count())->toBe($people)
            ->and(Household::query()->count())->toBe($households)
            ->and(Group::query()->count())->toBe($groups)
            ->and(fn () => app(CreateHousehold::class)(new HouseholdInput('F', null, null, [($this->member)('Léa', [$this->friends->id], ['Amis'])]), $this->user))->toThrow(GroupRefused::class)
            ->and(Household::query()->count())->toBe($households)
            ->and($this->friends->people()->count())->toBe(0);
    });

    it('refuses a new group beyond the group ceiling, without writing anything', function (): void {
        config()->set('guests.max_groups', 3);
        $people = Person::query()->count();

        expect(fn () => app(CreatePerson::class)($this->user, ($this->newGroupPerson)(['Cousins'])))->toThrow(GroupRefused::class)
            ->and(Person::query()->count())->toBe($people)
            ->and(Group::query()->count())->toBe(3);
    });

    it('refuses an actor without guests.edit, creating nothing', function (): void {
        $stranger = User::factory()->create();
        $groups = Group::query()->count();

        expect(fn () => app(CreatePerson::class)($stranger, ($this->newGroupPerson)(['Cousins'])))->toThrow(GuestsEditRefused::class)
            ->and(Group::query()->count())->toBe($groups)
            ->and(Person::query()->count())->toBe(0);
    });

    it('lets A reuse a name that exists only in wedding B (S5)', function (): void {
        $id = app(CreatePerson::class)($this->user, ($this->newGroupPerson)([$this->groupB->name]));

        expect(Group::query()->where('name', $this->groupB->name)->firstOrFail()->people()->pluck('people.id')->all())->toBe([$id])
            ->and($this->ab->inB(fn () => Group::query()->count()))->toBe(1)
            ->and($this->ab->inB(fn () => $this->groupB->people()->count()))->toBe(0);
    });

    it('adds a new group for a member created while updating a household, and rolls back when the name is taken', function (): void {
        $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [($this->member)('Marie')]), $this->user);
        $marie = Household::query()->findOrFail($id)->people()->firstOrFail();
        $existing = new HouseholdMemberInput($marie->id, 'Marie', 'Martin', PersonKind::Adult, null, null);

        expect(fn () => app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Famille Martin', null, null, [$existing, ($this->member)('Paul', [], ['AMIS'])], [$marie->id])))->toThrow(GroupRefused::class)
            ->and(Person::query()->count())->toBe(1);

        app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Famille Martin', null, null, [$existing, ($this->member)('Paul', [], ['Cousins'])], [$marie->id]));

        expect(Group::query()->where('name', 'Cousins')->firstOrFail()->people()->pluck('first_name')->all())->toBe(['Paul']);
    });

    describe('over HTTP', function (): void {
        $url = fn (string $path): string => 'https://'.config('hosts.app').'/w/alpha/guests'.$path;
        $personBody = fn (array $change = []): array => array_replace(['first_name' => 'Marie', 'last_name' => 'Martin', 'kind' => 'adult'], $change);

        it('creates a guest with a new group from the form', function () use ($url, $personBody): void {
            $this->actingAs($this->user)
                ->post($url('/people'), $personBody(['new_groups' => ['Cousins'], 'group_ids' => [$this->family->id]]))
                ->assertSessionHasNoErrors()
                ->assertRedirect();

            expect($this->ab->inA(fn () => Group::query()->where('name', 'Cousins')->firstOrFail()->people()->count()))->toBe(1)
                ->and($this->ab->inB(fn () => Group::query()->where('name', 'Cousins')->exists()))->toBeFalse();
        });

        it('shows a taken name as an error on the field and writes nothing', function () use ($url, $personBody): void {
            $this->actingAs($this->user)
                ->post($url('/people'), $personBody(['new_groups' => ['famille']]))
                ->assertSessionHasErrors(['new_groups' => __('guests.group.name_taken')]);

            expect($this->ab->inA(fn () => Person::query()->count()))->toBe(0);
        });

        it('validates the new group names', function () use ($url, $personBody): void {
            $this->actingAs($this->user)->post($url('/people'), $personBody(['new_groups' => [str_repeat('a', 81)]]))->assertSessionHasErrors('new_groups.0');
            $this->actingAs($this->user)->post($url('/people'), $personBody(['new_groups' => ['   ']]))->assertSessionHasErrors('new_groups.0');

            expect($this->ab->inA(fn () => Person::query()->count()))->toBe(0);
        });

        it('answers a non-member with 404 and creates nothing', function () use ($url, $personBody): void {
            $this->actingAs(User::factory()->create())->post($url('/people'), $personBody(['new_groups' => ['Cousins']]))->assertNotFound();

            expect($this->ab->inA(fn () => Group::query()->where('name', 'Cousins')->exists()))->toBeFalse();
        });

        it('creates a household with a new group shared by two members, and shows a taken name on the members field', function () use ($url): void {
            $member = fn (string $first, array $change = []): array => array_replace(['first_name' => $first, 'kind' => 'adult'], $change);

            $this->actingAs($this->user)
                ->post($url('/households'), ['name' => 'Famille Roux', 'members' => [$member('Léa', ['new_groups' => ['Cousins'], 'group_ids' => [$this->family->id]]), $member('Hugo', ['new_groups' => ['Cousins'], 'group_ids' => [$this->family->id]])]])
                ->assertSessionHasNoErrors();

            expect($this->ab->inA(fn () => Group::query()->where('name', 'Cousins')->firstOrFail()->people()->count()))->toBe(2)
                ->and($this->ab->inA(fn () => $this->family->people()->count()))->toBe(2);

            $before = $this->ab->inA(fn () => Household::query()->count());

            $this->actingAs($this->user)
                ->post($url('/households'), ['name' => 'Autre', 'members' => [$member('Zoé', ['new_groups' => ['cousins']])]])
                ->assertSessionHasErrors(['members' => __('guests.group.name_taken')]);

            expect($this->ab->inA(fn () => Household::query()->count()))->toBe($before);
        });
    });
});
