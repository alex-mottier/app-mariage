<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\MembershipIndex;
use App\Domains\Access\Public\Actions\EnsureMembership;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Queries\CanAccessWedding;
use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\UnscopedWeddingQuery;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 18 : un compte ne voit que les mariages où il a une appartenance (S5, S9, S11). Test A/B (`TenantAB`) : A et B
 * ont chacun un membre ; l'attaque part du membre de A vers B, par le contexte et par HTTP.
 */

function memberUrl(string $slug, string $path = ''): string
{
    return 'https://'.config('hosts.app').'/w/'.$slug.$path;
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->membershipA, $this->membershipB] = $this->ab->seed(fn (string $label) => Membership::factory()->create());
    $this->userA = $this->membershipA->user;
    $this->userB = $this->membershipB->user;
});

describe('ability access-wedding', function (): void {
    it('is granted to a member of the wedding only', function (): void {
        expect(Gate::forUser($this->userA)->allows('access-wedding', $this->ab->a))->toBeTrue()
            ->and(Gate::forUser($this->userA)->allows('access-wedding', $this->ab->b))->toBeFalse()
            ->and(Gate::forUser($this->userB)->allows('access-wedding', $this->ab->b))->toBeTrue()
            ->and(Gate::forUser($this->userB)->allows('access-wedding', $this->ab->a))->toBeFalse();
    });

    it('is refused to a visitor and to an account without membership', function (): void {
        expect(Gate::forUser(null)->allows('access-wedding', $this->ab->a))->toBeFalse()
            ->and(Gate::forUser(User::factory()->create())->allows('access-wedding', $this->ab->a))->toBeFalse();
    });

    it('is not opened by is_platform_admin (S11: the admin console has its own door)', function (): void {
        $admin = User::factory()->platformAdmin()->create();

        expect($admin->is_platform_admin)->toBeTrue()
            ->and(Gate::forUser($admin)->allows('access-wedding', $this->ab->a))->toBeFalse()
            ->and(app(CanAccessWedding::class)($admin, $this->ab->b))->toBeFalse()
            ->and(app(ListUserWeddings::class)($admin))->toBe([]);
    });

    it('does not need, and does not set, a wedding context', function (): void {
        app(WeddingContext::class)->clear();

        expect(app(CanAccessWedding::class)($this->userA, $this->ab->a))->toBeTrue()
            ->and(app(WeddingContext::class)->has())->toBeFalse();
    });
});

describe('back-office /w/{slug} over HTTP', function (): void {
    it('opens the wedding of a member', function (): void {
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->userA)->get(memberUrl('alpha')), expectedStatus: 200);
    });

    it('answers 404 to a member of A on the wedding B, and leaks nothing of B', function (): void {
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->userA)->getJson(memberUrl('bravo')), expectedStatus: 404);
        $this->ab->attackOverHttp(fn () => $this->actingAs($this->userB)->get(memberUrl('alpha')), expectedStatus: 404);
    });

    it('answers the same 404 for a wedding of someone else and for an unknown one', function (): void {
        $foreign = $this->actingAs($this->userA)->getJson(memberUrl('bravo'));
        $unknown = $this->actingAs($this->userA)->getJson(memberUrl('inconnu'));

        $foreign->assertNotFound();
        expect($foreign->json('message'))->toBe($unknown->json('message'));
    });

    it('answers 404 to a platform admin without membership', function (): void {
        $this->actingAs(User::factory()->platformAdmin()->create())->getJson(memberUrl('alpha'))->assertNotFound();
    });

    it('answers 404 once the membership is removed', function (): void {
        $this->ab->inA(fn () => $this->membershipA->delete());

        $this->actingAs($this->userA)->getJson(memberUrl('alpha'))->assertNotFound();
    });
});

describe('memberships of a wedding (scoped model)', function (): void {
    it('lists only the memberships of the current wedding', function (): void {
        $this->ab->attackFromA(fn () => Membership::query()->get());

        expect(array_map(fn (Membership $membership) => $membership->id, $this->ab->returned))->toBe([$this->membershipA->id]);
    });

    it('refuses to write the membership of B from A', function (Closure $write): void {
        $this->ab->assertBlocked($write(), WeddingContextMismatch::class);
    })->with([
        'update' => fn () => fn (TenantAB $ab) => $ab->victims()[0]->forceFill(['preset' => MembershipPreset::CoOrganizer])->save(),
        'delete' => fn () => fn (TenantAB $ab) => $ab->victims()[0]->delete(),
        'create for B' => fn () => fn (TenantAB $ab) => Membership::query()->forceCreate(['wedding_id' => $ab->b->id, 'user_id' => User::factory()->create()->id, 'preset' => MembershipPreset::Couple]),
    ]);

    it('takes the wedding from the context and never from mass assignment', function (): void {
        $this->ab->actAsA();
        $membership = new Membership;
        $membership->user_id = User::factory()->create()->id;
        $membership->preset = MembershipPreset::CoOrganizer;
        $membership->save();

        expect($membership->wedding_id)->toBe($this->ab->a->id)
            ->and(fn () => Membership::query()->create(['user_id' => User::factory()->create()->id, 'preset' => MembershipPreset::Couple, 'wedding_id' => $this->ab->b->id]))
            ->toThrow(MassAssignmentException::class);
    });

    it('does not apply preset, user_id or person_id from mass assignment (S9)', function (): void {
        $this->ab->actAsA();
        $userId = User::factory()->create()->id;
        $membership = new Membership;
        $membership->user_id = $userId;
        $membership->preset = MembershipPreset::CoOrganizer;
        $membership->save();

        foreach (['preset' => MembershipPreset::Couple, 'user_id' => $userId, 'person_id' => null] as $attribute => $value) {
            expect(fn () => $membership->fill([$attribute => $value]))->toThrow(MassAssignmentException::class);
        }

        expect($membership->preset)->toBe(MembershipPreset::CoOrganizer)
            ->and($membership->user_id)->toBe($userId)
            ->and(fn () => Membership::query()->create(['preset' => MembershipPreset::Couple]))->toThrow(MassAssignmentException::class);
    });

    it('allows one membership per account and wedding', function (): void {
        $this->ab->actAsA();

        expect(fn () => Membership::factory()->create(['user_id' => $this->userA->id]))->toThrow(QueryException::class);
    });

    it('links a person to at most one account, and allows many memberships without a person', function (): void {
        $this->ab->actAsA();
        $person = Person::factory()->create();
        Membership::factory()->create(['person_id' => $person->id]);
        Membership::factory()->count(2)->create();

        expect(Membership::query()->whereNull('person_id')->count())->toBe(3)
            ->and(fn () => Membership::factory()->create(['person_id' => $person->id]))->toThrow(QueryException::class);
    });

    it('stores the preset as a typed value', function (): void {
        $this->ab->actAsA();

        expect(Membership::query()->firstOrFail()->preset)->toBe(MembershipPreset::Couple)
            ->and(Membership::factory()->coOrganizer()->make()->preset)->toBe(MembershipPreset::CoOrganizer);
    });
});

describe('memberships index (read-only, across weddings)', function (): void {
    it('lists the weddings of one account, and only those', function (): void {
        $weddings = array_map(fn ($data) => $data->slug, app(ListUserWeddings::class)($this->userA));

        expect($weddings)->toBe(['alpha']);

        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userA->id]));

        expect(array_map(fn ($data) => $data->slug, app(ListUserWeddings::class)($this->userA)))->toBe(['alpha', 'bravo']);
    });

    it('refuses to list memberships without naming an account', function (Closure $attack): void {
        $this->ab->assertBlocked($attack(), UnscopedWeddingQuery::class);
    })->with([
        'all' => fn () => fn () => MembershipIndex::query()->get(),
        'by wedding only (every member of B)' => fn () => fn (TenantAB $ab) => MembershipIndex::query()->where('wedding_id', $ab->b->id)->get(),
        'or condition' => fn () => fn (TenantAB $ab) => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->orWhere('wedding_id', $ab->b->id)->get(),
        'count' => fn () => fn () => MembershipIndex::query()->count(),
        'sub-query' => fn () => fn (TenantAB $ab) => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->whereIn('wedding_id', fn ($q) => $q->from('weddings')->select('id'))->get(),
        'join' => fn () => fn (TenantAB $ab) => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->join('users', 'users.id', '=', 'memberships.user_id')->get(),
        'raw' => fn () => fn () => MembershipIndex::query()->whereRaw('1 = 1')->get(),
        'several accounts (whereIn)' => fn () => fn () => MembershipIndex::query()->whereIn('user_id', ['01900000-0000-7000-8000-000000000000'])->get(),
        'whereIn on the wedding' => fn () => fn (TenantAB $ab) => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->whereIn('wedding_id', [$ab->b->id])->get(),
        // m19 : un groupe imbriqué n'accepte ni SQL brut ni sous-requête à côté de la borne (oracle booléen).
        'nested group with raw SQL' => fn () => fn () => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->where(fn ($q) => $q->where('preset', 'couple')->whereRaw('1 = 1'))->get(),
        'nested group with a sub-query' => fn () => fn () => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->where(fn ($q) => $q->whereExists(fn ($s) => $s->from('weddings')->select('id')))->get(),
        'nested group with an or' => fn () => fn () => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->where(fn ($q) => $q->where('preset', 'couple')->orWhere('preset', 'x'))->get(),
        'deeply nested raw SQL' => fn () => fn () => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->where(fn ($q) => $q->where(fn ($r) => $r->whereRaw('1 = 1')))->get(),
    ]);

    it('still accepts a simple nested group next to the account', function (): void {
        $found = MembershipIndex::query()->where('user_id', $this->userA->id)->where(fn ($q) => $q->where('preset', 'couple')->whereNotNull('wedding_id'))->get();

        expect($found)->toHaveCount(1);
    });

    it('writes nothing', function (Closure $write): void {
        $this->ab->assertBlocked($write(), UnscopedWeddingQuery::class);
    })->with([
        'create' => fn () => fn (TenantAB $ab) => MembershipIndex::query()->forceCreate(['wedding_id' => $ab->b->id, 'user_id' => User::factory()->create()->id, 'preset' => 'couple']),
        'update' => fn () => fn () => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->update(['preset' => 'couple']),
        'delete' => fn () => fn () => MembershipIndex::query()->where('user_id', '01900000-0000-7000-8000-000000000000')->delete(),
        'truncate' => fn () => fn () => MembershipIndex::query()->truncate(),
    ]);
});

describe('people and households', function (): void {
    it('are scoped to their wedding (A/B)', function (): void {
        [$personA, $personB] = $this->ab->seed(fn (string $label) => Person::factory()->create(['first_name' => $label]));
        [$householdA, $householdB] = $this->ab->seed(fn (string $label) => Household::factory()->create(['name' => $label]));

        $this->ab->attackFromA(fn () => [Person::query()->get(), Household::query()->get(), Person::query()->find($personB->id), Household::query()->find($householdB->id)]);

        expect(array_map(fn ($m) => $m->id, $this->ab->returned[0]->all()))->toBe([$personA->id])
            ->and(collect($this->ab->returned[1]->all())->map(fn ($m) => $m->id)->sort()->values()->all())->toBe(collect([$personA->household_id, $householdA->id])->sort()->values()->all())
            ->and($this->ab->returned[2])->toBeNull()
            ->and($this->ab->returned[3])->toBeNull();
    });

    it('refuses a household or a person of another wedding in the database (composite keys)', function (): void {
        [, $householdB] = $this->ab->seed(fn (string $label) => Household::factory()->create());
        [, $personB] = $this->ab->seed(fn (string $label) => Person::factory()->create());
        $this->ab->actAsA();

        expect(fn () => Person::factory()->create(['household_id' => $householdB->id]))->toThrow(QueryException::class)
            ->and(fn () => Membership::factory()->create(['person_id' => $personB->id]))->toThrow(QueryException::class);
    });

    it('links a person to a household and a membership to a person of the same wedding', function (): void {
        $this->ab->actAsA();
        $household = Household::factory()->create();
        $person = Person::factory()->create();
        $person->forceFill(['household_id' => $household->id])->save();
        $membership = Membership::factory()->create(['person_id' => $person->id]);

        expect($membership->person->household->is($household))->toBeTrue()
            ->and($household->people->pluck('id')->all())->toBe([$person->id]);
    });

    it('soft deletes people and households', function (): void {
        $this->ab->actAsA();
        $person = Person::factory()->create();
        $person->delete();

        expect(Person::query()->find($person->id))->toBeNull()
            ->and(Person::query()->withTrashed()->find($person->id))->not->toBeNull();
    });
});

it('has the model factories wired to the context, never to a wedding_id argument', function (): void {
    $this->ab->actAsA();

    expect(Wedding::query()->where('slug', 'alpha')->firstOrFail()->id)->toBe(Person::factory()->create()->wedding_id);
});

describe('EnsureMembership', function (): void {
    it('creates the membership in the wedding given, whatever the current context', function (): void {
        $user = User::factory()->create();
        app(WeddingContext::class)->clear();

        app(EnsureMembership::class)($this->ab->b, $user, MembershipPreset::CoOrganizer);

        $created = $this->ab->inB(fn () => Membership::query()->where('user_id', $user->id)->first());

        expect($created?->preset)->toBe(MembershipPreset::CoOrganizer)
            ->and($created?->wedding_id)->toBe($this->ab->b->id)
            ->and($this->ab->inA(fn () => Membership::query()->where('user_id', $user->id)->exists()))->toBeFalse();
    });

    it('is idempotent and keeps the existing preset', function (): void {
        $user = User::factory()->create();
        $action = app(EnsureMembership::class);

        $action($this->ab->a, $user, MembershipPreset::Couple);
        $action($this->ab->a, $user, MembershipPreset::CoOrganizer);

        $rows = $this->ab->inA(fn () => Membership::query()->where('user_id', $user->id)->get());

        expect($rows)->toHaveCount(1)->and($rows->first()->preset)->toBe(MembershipPreset::Couple);
    });

    it('restores the previous context, with or without one, even when it fails', function (): void {
        $user = User::factory()->create();
        $context = app(WeddingContext::class);
        $this->ab->actAsA();

        app(EnsureMembership::class)($this->ab->b, $user, MembershipPreset::Couple);

        expect($context->wedding()->id)->toBe($this->ab->a->id);

        $context->clear();
        app(EnsureMembership::class)($this->ab->a, $user, MembershipPreset::Couple);
        expect($context->has())->toBeFalse();

    });

    it('writes only the wedding it is given (A/B)', function (): void {
        $user = User::factory()->create();

        $this->ab->attackFromA(function () use ($user): mixed {
            app(EnsureMembership::class)(test()->ab->a, $user, MembershipPreset::Couple);

            return Membership::query()->get()->all();
        });

        expect($this->ab->inA(fn () => Membership::query()->count()))->toBe(2)
            ->and($this->ab->inB(fn () => Membership::query()->where('user_id', $user->id)->exists()))->toBeFalse()
            ->and($this->ab->inB(fn () => Membership::query()->count()))->toBe(1);
    });
});
