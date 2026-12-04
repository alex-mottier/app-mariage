<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\PinWedding;
use App\Domains\Access\Public\Actions\RecordWeddingOpened;
use App\Domains\Access\Public\Actions\UnpinWedding;
use App\Domains\Access\Public\Data\UserWeddingData;
use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 18e : épinglés et récents par compte, portés par l'appartenance (une ligne par mariage et par compte). Les
 * Actions écrivent dans le contexte du mariage, pour le seul compte donné ; la lecture passe par `ListUserWeddings`
 * (un compte désigné). Test A/B : un compte ne lit ni n'écrit les épingles d'un autre, et un mariage dont
 * l'appartenance est retirée disparaît.
 */

function joinWedding(User $user, string $slug, array $attributes = []): Wedding
{
    $wedding = Wedding::query()->where('slug', $slug)->first() ?? Wedding::factory()->create(['slug' => $slug, ...$attributes]);
    app(WeddingContext::class)->run($wedding, fn () => Membership::query()->where('user_id', $user->id)->exists() || Membership::factory()->create(['user_id' => $user->id]));

    return $wedding;
}

/** @return array<string, array{int|null, int|null}> slug => [pinRank, recentRank] */
function ranks(User $user): array
{
    $ranks = [];

    foreach (app(ListUserWeddings::class)($user) as $wedding) {
        $ranks[$wedding->slug] = [$wedding->pinRank, $wedding->recentRank];
    }

    return $ranks;
}

function membershipOf(Wedding $wedding, User $user): Membership
{
    return app(WeddingContext::class)->run($wedding, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
}

beforeEach(function (): void {
    $this->user = User::factory()->create();
});

describe('pins', function (): void {
    it('pins and unpins a wedding for the account, in pin order', function (): void {
        $a = joinWedding($this->user, 'alpha', ['wedding_date' => '2027-01-01']);
        $b = joinWedding($this->user, 'bravo', ['wedding_date' => '2027-02-01']);
        joinWedding($this->user, 'charlie', ['wedding_date' => '2027-03-01']);

        expect(ranks($this->user))->toBe(['alpha' => [null, null], 'bravo' => [null, null], 'charlie' => [null, null]]);

        $this->travel(1)->second();
        app(PinWedding::class)($b, $this->user);
        $this->travel(1)->second();
        app(PinWedding::class)($a, $this->user);

        expect(ranks($this->user))->toBe(['alpha' => [2, null], 'bravo' => [1, null], 'charlie' => [null, null]]);

        app(UnpinWedding::class)($b, $this->user);

        expect(ranks($this->user))->toBe(['alpha' => [1, null], 'bravo' => [null, null], 'charlie' => [null, null]]);
    });

    it('keeps the position of a wedding that is pinned again', function (): void {
        $a = joinWedding($this->user, 'alpha');
        $b = joinWedding($this->user, 'bravo');

        app(PinWedding::class)($a, $this->user);
        $this->travel(5)->seconds();
        app(PinWedding::class)($b, $this->user);
        $this->travel(5)->seconds();
        app(PinWedding::class)($a, $this->user);

        expect(ranks($this->user)['alpha'][0])->toBe(1)->and(ranks($this->user)['bravo'][0])->toBe(2);
    });

    it('does nothing for a wedding the account does not belong to, and does not create a membership', function (): void {
        $foreign = Wedding::factory()->create(['slug' => 'etranger']);

        app(PinWedding::class)($foreign, $this->user);
        app(RecordWeddingOpened::class)($foreign, $this->user);

        expect(app(WeddingContext::class)->run($foreign, fn () => Membership::query()->count()))->toBe(0)
            ->and(ranks($this->user))->toBe([]);
    });

    it('restores the previous context after writing', function (): void {
        $a = joinWedding($this->user, 'alpha');
        app(WeddingContext::class)->clear();

        app(PinWedding::class)($a, $this->user);

        expect(app(WeddingContext::class)->has())->toBeFalse();
    });
});

describe('recents', function (): void {
    it('ranks opened weddings, the latest first', function (): void {
        $a = joinWedding($this->user, 'alpha');
        $b = joinWedding($this->user, 'bravo');
        joinWedding($this->user, 'charlie');

        app(RecordWeddingOpened::class)($a, $this->user);
        $this->travel(10)->minutes();
        app(RecordWeddingOpened::class)($b, $this->user);

        expect(ranks($this->user))->toBe(['alpha' => [null, 2], 'bravo' => [null, 1], 'charlie' => [null, null]]);
    });

    it('does not rewrite the row when the wedding was opened less than a minute ago', function (): void {
        $a = joinWedding($this->user, 'alpha');
        app(RecordWeddingOpened::class)($a, $this->user);
        $first = membershipOf($a, $this->user)->last_opened_at;

        $this->travel(30)->seconds();
        app(RecordWeddingOpened::class)($a, $this->user);
        expect(membershipOf($a, $this->user)->last_opened_at->equalTo($first))->toBeTrue();

        $this->travel(31)->seconds();
        app(RecordWeddingOpened::class)($a, $this->user);
        expect(membershipOf($a, $this->user)->last_opened_at->greaterThan($first))->toBeTrue();
    });

    it('does not touch the membership update date', function (): void {
        $a = joinWedding($this->user, 'alpha');
        $before = membershipOf($a, $this->user)->updated_at;

        $this->travel(2)->hours();
        app(RecordWeddingOpened::class)($a, $this->user);

        expect(membershipOf($a, $this->user)->updated_at->equalTo($before))->toBeTrue();
    });
});

describe('isolation between accounts and weddings (A/B)', function (): void {
    beforeEach(function (): void {
        $this->ab = TenantAB::fresh();
        $this->userA = User::factory()->create();
        $this->userB = User::factory()->create();
        $this->other = User::factory()->create();
        // userA : A. userB : B. `other` : A et B (compte partagé), pour montrer que les épingles sont par compte.
        $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->userA->id]));
        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->userB->id]));
        $this->ab->inA(fn () => Membership::factory()->create(['user_id' => $this->other->id]));
        $this->ab->inB(fn () => Membership::factory()->create(['user_id' => $this->other->id]));
    });

    it('does not let an account read the pins or the recents of another account', function (): void {
        app(PinWedding::class)($this->ab->a, $this->other);
        app(RecordWeddingOpened::class)($this->ab->b, $this->other);

        expect(ranks($this->userA))->toBe(['alpha' => [null, null]])
            ->and(ranks($this->userB))->toBe(['bravo' => [null, null]])
            ->and(ranks($this->other))->toBe(['alpha' => [1, null], 'bravo' => [null, 1]]);
    });

    it('does not let an account write the pins of another account in the same wedding', function (): void {
        app(PinWedding::class)($this->ab->a, $this->userA);

        expect(membershipOf($this->ab->a, $this->other)->pinned_at)->toBeNull()
            ->and(membershipOf($this->ab->a, $this->userA)->pinned_at)->not->toBeNull();
    });

    it('does not let an account pin or open a wedding of someone else', function (): void {
        // userA n'a pas d'appartenance à B : rien ne s'écrit, et B reste intact.
        $this->ab->attackFromA(function (TenantAB $ab): array {
            app(PinWedding::class)($ab->b, $this->userA);
            app(RecordWeddingOpened::class)($ab->b, $this->userA);

            return ranks($this->userA);
        });

        expect(membershipOf($this->ab->b, $this->userB)->pinned_at)->toBeNull()
            ->and(membershipOf($this->ab->b, $this->userB)->last_opened_at)->toBeNull();
    });

    it('lists nothing for an account that has no membership, whatever the pins of the others', function (): void {
        app(PinWedding::class)($this->ab->a, $this->userA);
        app(PinWedding::class)($this->ab->b, $this->userB);

        expect(app(ListUserWeddings::class)(User::factory()->create()))->toBe([]);
    });

    it('drops a wedding from the pins and the recents once the membership is removed', function (): void {
        app(PinWedding::class)($this->ab->a, $this->other);
        app(PinWedding::class)($this->ab->b, $this->other);
        app(RecordWeddingOpened::class)($this->ab->a, $this->other);

        $this->ab->inA(fn () => membershipOf($this->ab->a, $this->other)->delete());

        expect(ranks($this->other))->toBe(['bravo' => [1, null]]);
    });
});

describe('list query', function (): void {
    it('reads the weddings in a fixed number of queries', function (): void {
        foreach (range(1, 6) as $n) {
            joinWedding($this->user, "mariage-{$n}");
        }

        DB::enableQueryLog();
        $weddings = app(ListUserWeddings::class)($this->user);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($weddings)->toHaveCount(6)->and($queries)->toBe(2);
    });

    it('exposes only ranks, never dates, to the DTO', function (): void {
        $a = joinWedding($this->user, 'alpha');
        app(PinWedding::class)($a, $this->user);

        expect(array_keys(app(ListUserWeddings::class)($this->user)[0]->toArray()))
            ->toBe(['slug', 'partnerOne', 'partnerTwo', 'date', 'pinRank', 'recentRank', 'venue'])
            ->and(app(ListUserWeddings::class)($this->user)[0])->toBeInstanceOf(UserWeddingData::class);
    });
});
