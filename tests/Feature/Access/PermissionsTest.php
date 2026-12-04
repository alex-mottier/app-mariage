<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Grant;
use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 19 : catalogue, préréglages en code, grants (personne ou groupe) et résolveur (S9, S12). Les listes attendues sont
 * écrites en dur : un préréglage qui change doit changer ce test (un co-organisateur ne gagne jamais une permission
 * sensible par accident).
 */

/**
 * @param  list<Permission>  $permissions
 * @return list<string>
 */
function permissionValues(array $permissions): array
{
    $values = array_map(fn (Permission $permission): string => $permission->value, $permissions);
    sort($values);

    return $values;
}

/** Ce que fait Octane entre deux requêtes : les services `scoped` sont oubliés, le contexte est reposé par la requête. */
function startNewRequest(Wedding $wedding): void
{
    app()->forgetScopedInstances();
    app(WeddingContext::class)->set($wedding);
}

/** Sur Postgres une erreur SQL avorte la transaction du test : chaque refus attendu passe par un point de reprise. */
function refusedByDatabase(Closure $write): Closure
{
    return fn () => DB::transaction($write);
}

function resolvedValues(User $user): array
{
    $values = app(ResolvePermissions::class)($user)->values();
    sort($values);

    return $values;
}

const CO_ORGANIZER_PERMISSIONS = [
    'events.manage', 'guests.edit', 'guests.view', 'media.manage', 'planning.edit', 'planning.view', 'rsvp.manage', 'site.edit',
];

describe('catalog', function (): void {
    it('lists the permissions of the plan, once each, as module.action', function (): void {
        $values = array_map(fn (Permission $permission): string => $permission->value, Permission::cases());

        expect($values)->toContain('guests.health.view', 'budget.view', 'site.publish', 'team.manage', 'wedding.export')
            ->and($values)->toHaveCount(15)
            ->and(array_unique($values))->toHaveCount(15);

        foreach ($values as $value) {
            expect($value)->toMatch('/^[a-z]+(\.[a-z]+)+$/');
        }
    });
});

describe('presets', function (): void {
    it('gives the couple every permission', function (): void {
        expect(MembershipPreset::Couple->permissions())->toBe(Permission::cases());
    });

    it('gives the co-organizer neither site.publish nor guests.health.view, nor any amount, team, export or settings', function (): void {
        expect(permissionValues(MembershipPreset::CoOrganizer->permissions()))->toBe(CO_ORGANIZER_PERMISSIONS);

        foreach ([Permission::SitePublish, Permission::GuestsHealthView, Permission::BudgetView, Permission::BudgetEdit, Permission::TeamManage, Permission::WeddingExport, Permission::WeddingSettings] as $forbidden) {
            expect(in_array($forbidden, MembershipPreset::CoOrganizer->permissions(), true))->toBeFalse($forbidden->value);
        }
    });

    it('gives the co-organizer with budget the budget and nothing sensitive else', function (): void {
        $permissions = MembershipPreset::CoOrganizerWithBudget->permissions();

        expect(permissionValues($permissions))->toBe(['budget.edit', 'budget.view', ...CO_ORGANIZER_PERMISSIONS])
            ->and(in_array(Permission::SitePublish, $permissions, true))->toBeFalse()
            ->and(in_array(Permission::GuestsHealthView, $permissions, true))->toBeFalse();
    });

    it('has a stored value per preset that the database round-trips', function (): void {
        expect(MembershipPreset::from('co_organizer_budget'))->toBe(MembershipPreset::CoOrganizerWithBudget);

        $ab = TenantAB::fresh();
        $ab->actAsA();
        $membership = Membership::factory()->create(['preset' => MembershipPreset::CoOrganizerWithBudget]);

        expect($membership->fresh()->preset)->toBe(MembershipPreset::CoOrganizerWithBudget);
    });
});

describe('resolver', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
    });

    it('resolves each preset to exactly its permissions', function (MembershipPreset $preset, array $expected): void {
        $user = Membership::factory()->create(['preset' => $preset])->user;

        expect(resolvedValues($user))->toBe($expected);
    })->with([
        'couple' => [MembershipPreset::Couple, fn () => permissionValues(Permission::cases())],
        'co-organizer' => [MembershipPreset::CoOrganizer, CO_ORGANIZER_PERMISSIONS],
        'co-organizer with budget' => [MembershipPreset::CoOrganizerWithBudget, ['budget.edit', 'budget.view', ...CO_ORGANIZER_PERMISSIONS]],
    ]);

    it('gives nothing to an account without membership, and platform admin changes nothing (S11)', function (): void {
        expect(resolvedValues(User::factory()->create()))->toBe([])
            ->and(resolvedValues(User::factory()->platformAdmin()->create()))->toBe([]);
    });

    it('adds a grant of the person to the preset', function (): void {
        $person = Person::factory()->create();
        $user = Membership::factory()->create(['person_id' => $person->id, 'preset' => MembershipPreset::CoOrganizer])->user;

        expect(resolvedValues($user))->not->toContain('budget.view');

        Grant::factory()->forPerson($person)->permission(Permission::BudgetView)->create();
        startNewRequest($this->ab->a);

        expect(resolvedValues($user))->toContain('budget.view')
            ->and(resolvedValues($user))->not->toContain('site.publish');
    });

    it('adds the grants of the groups of the person, and only those', function (): void {
        $person = Person::factory()->create();
        $user = Membership::factory()->create(['person_id' => $person->id, 'preset' => MembershipPreset::CoOrganizer])->user;
        $mine = Group::factory()->create();
        $other = Group::factory()->create();
        $mine->people()->attach($person);
        Grant::factory()->forGroup($mine)->permission(Permission::SitePublish)->create();
        Grant::factory()->forGroup($other)->permission(Permission::GuestsHealthView)->create();

        expect(resolvedValues($user))->toContain('site.publish')
            ->and(resolvedValues($user))->not->toContain('guests.health.view');
    });

    it('does not use the grants of a person who is not the account\'s', function (): void {
        $someone = Person::factory()->create();
        $user = Membership::factory()->create(['preset' => MembershipPreset::CoOrganizer])->user;
        Grant::factory()->forPerson($someone)->permission(Permission::BudgetView)->create();

        expect(resolvedValues($user))->toBe(CO_ORGANIZER_PERMISSIONS);
    });

    it('ignores a stored permission that is no longer in the catalog instead of failing or granting', function (): void {
        $person = Person::factory()->create();
        $user = Membership::factory()->create(['person_id' => $person->id, 'preset' => MembershipPreset::CoOrganizer])->user;
        $grant = Grant::factory()->forPerson($person)->create();
        DB::table('grants')->where('id', $grant->id)->update(['permission' => 'removed.permission']);

        expect(resolvedValues($user))->toBe(CO_ORGANIZER_PERMISSIONS);
    });

    it('keeps the result for the request: one resolution reads the database once', function (): void {
        $person = Person::factory()->create();
        $user = Membership::factory()->create(['person_id' => $person->id])->user;
        resolvedValues($user);

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        resolvedValues($user);
        resolvedValues($user);

        expect($queries)->toBe(0);
    });

    it('forgets the result between requests and jobs (scoped, Octane)', function (): void {
        $person = Person::factory()->create();
        $user = Membership::factory()->create(['person_id' => $person->id, 'preset' => MembershipPreset::CoOrganizer])->user;
        expect(resolvedValues($user))->not->toContain('site.publish');

        Grant::factory()->forPerson($person)->permission(Permission::SitePublish)->create();
        expect(resolvedValues($user))->not->toContain('site.publish');

        startNewRequest($this->ab->a);

        expect(resolvedValues($user))->toContain('site.publish');
    });

    it('fails closed without a wedding context', function (): void {
        $user = Membership::factory()->create()->user;
        app(WeddingContext::class)->clear();

        expect(fn () => resolvedValues($user))->toThrow(MissingWeddingContext::class);
    });
});

describe('grants', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->ab->actAsA();
    });

    it('has no mass-assignable attribute', function (): void {
        $person = Person::factory()->create();

        foreach (['person_id' => $person->id, 'permission' => 'site.publish', 'source' => 'manual', 'locked' => true, 'wedding_id' => $this->ab->b->id] as $attribute => $value) {
            expect(fn () => (new Grant)->fill([$attribute => $value]))->toThrow(MassAssignmentException::class);
        }
    });

    it('refuses a grant without subject or with two subjects', function (): void {
        $person = Person::factory()->create();
        $group = Group::factory()->create();

        expect(fn () => Grant::factory()->create())->toThrow(LogicException::class)
            ->and(fn () => Grant::factory()->forPerson($person)->forGroup($group)->create())->toThrow(LogicException::class);
    });

    it('refuses in the database a mass update to zero or two subjects', function (): void {
        $person = Person::factory()->create();
        $group = Group::factory()->create();
        $grant = Grant::factory()->forPerson($person)->create();

        foreach ([['person_id' => null, 'group_id' => null], ['person_id' => $person->id, 'group_id' => $group->id]] as $subjects) {
            expect(refusedByDatabase(fn () => Grant::query()->whereKey($grant->id)->update($subjects)))->toThrow(QueryException::class);
        }

        expect($grant->fresh()->person_id)->toBe($person->id);
    });

    it('stores one grant per subject and permission', function (): void {
        $person = Person::factory()->create();
        Grant::factory()->forPerson($person)->permission(Permission::BudgetView)->create();

        expect(refusedByDatabase(fn () => Grant::factory()->forPerson($person)->permission(Permission::BudgetView)->create()))->toThrow(QueryException::class);
        expect(Grant::factory()->forPerson($person)->permission(Permission::BudgetEdit)->create()->source)->toBe(GrantSource::Manual);
    });

    it('refuses a subject of another wedding in the database (composite keys)', function (): void {
        [, $personB] = $this->ab->seed(fn () => Person::factory()->create());
        [, $groupB] = $this->ab->seed(fn () => Group::factory()->create());
        $this->ab->actAsA();

        expect(refusedByDatabase(fn () => Grant::factory()->forPerson($personB)->create()))->toThrow(QueryException::class)
            ->and(refusedByDatabase(fn () => Grant::factory()->forGroup($groupB)->create()))->toThrow(QueryException::class)
            ->and(refusedByDatabase(fn () => Group::factory()->create()->people()->attach($personB)))->toThrow(QueryException::class);
    });
});

describe('isolation A/B', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        [$this->personA, $this->personB] = $this->ab->seed(fn () => Person::factory()->create());
        [$this->groupA, $this->groupB] = $this->ab->seed(fn () => Group::factory()->create());
        [$this->memberA, $this->memberB] = $this->ab->seed(fn () => Membership::factory()->create(['person_id' => Person::query()->firstOrFail()->id, 'preset' => MembershipPreset::CoOrganizer]));
        [$this->grantA, $this->grantB] = $this->ab->seed(fn () => Grant::factory()->forPerson(Person::query()->firstOrFail())->permission(Permission::BudgetView)->create());
        $this->ab->inB(fn () => Grant::factory()->forGroup(Group::query()->firstOrFail())->permission(Permission::SitePublish)->create());
    });

    it('never reads the grants, groups or people of B from A', function (): void {
        $this->ab->attackFromA(fn (TenantAB $ab) => [
            Grant::query()->get(),
            Grant::query()->find($this->grantB->id),
            Grant::query()->where('permission', 'site.publish')->get(),
            Group::query()->find($this->groupB->id),
            Grant::query()->whereHas('person', fn ($q) => $q->whereKey($this->personB->id))->get(),
        ]);

        expect($this->ab->returned[0]->pluck('id')->all())->toBe([$this->grantA->id])
            ->and($this->ab->returned[1])->toBeNull()
            ->and($this->ab->returned[2]->all())->toBe([])
            ->and($this->ab->returned[3])->toBeNull()
            ->and($this->ab->returned[4]->all())->toBe([]);
    });

    it('refuses to rewrite or delete a grant of B from A', function (Closure $attack): void {
        $this->ab->assertBlocked($attack, WeddingContextMismatch::class);
    })->with([
        'update' => function (TenantAB $ab) {
            $victim = $ab->victims()[3];
            $victim->locked = true;

            return $victim->save();
        },
        'delete' => fn (TenantAB $ab) => $ab->victims()[3]->delete(),
    ]);

    it('does not touch the grants of B with a mass write from A', function (): void {
        $this->ab->attackFromA(fn () => [
            Grant::query()->whereKey($this->grantB->id)->update(['permission' => Permission::TeamManage->value]),
            Grant::query()->whereKey($this->grantB->id)->delete(),
        ]);

        expect($this->ab->returned)->toBe([0, 0]);
    });

    it('resolves an account of B in A to nothing, and an account of both wedding by wedding', function (): void {
        $userB = $this->memberB->user;
        $both = User::factory()->create();
        $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $both->id, 'preset' => MembershipPreset::CoOrganizer]));
        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $both->id, 'preset' => MembershipPreset::Couple]));

        $this->ab->attackFromA(fn () => [
            app(ResolvePermissions::class)($userB)->values(),
            app(ResolvePermissions::class)($both)->values(),
            $this->ab->inB(fn () => count(app(ResolvePermissions::class)($both)->values())),
            app(ResolvePermissions::class)($both)->values(),
        ]);

        // Dans B (Mariés), `both` a tout ; revenu dans A, le résultat de A n'a pas été remplacé par celui de B.
        expect($this->ab->returned[0])->toBe([])
            ->and($this->ab->returned[1])->toHaveCount(8)
            ->and($this->ab->returned[2])->toBe(15)
            ->and($this->ab->returned[3])->toHaveCount(8)
            ->and($this->ab->returned[1])->not->toContain('site.publish');
    });

    it('does not apply the grants of B to the account of A', function (): void {
        $this->ab->attackFromA(fn () => app(ResolvePermissions::class)($this->memberA->user)->values());

        // A : co-organisateur + son grant `budget.view` ; jamais `site.publish` (grant de groupe de B).
        expect($this->ab->returned)->toContain('budget.view')
            ->and($this->ab->returned)->not->toContain('site.publish');
    });
});
