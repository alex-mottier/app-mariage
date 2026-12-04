<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Data\UserWeddingData;
use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;

/*
 * Tâche 18d : la liste des mariages du compte alimente le lanceur, le sélecteur et ⌘K. Elle porte ce qu'il faut pour
 * reconnaître un mariage (prénoms, date), triée par date (les sans-date en dernier), et seulement les mariages du compte.
 */

function memberOf(User $user, array $attributes): Wedding
{
    $wedding = Wedding::factory()->create($attributes);
    app(WeddingContext::class)->run($wedding, fn () => Membership::factory()->create(['user_id' => $user->id]));

    return $wedding;
}

it('exposes the couple names and the date of each wedding as a DTO', function (): void {
    $user = User::factory()->create();
    memberOf($user, ['slug' => 'lea-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13', 'venue' => 'Cully, Lavaux']);

    $weddings = app(ListUserWeddings::class)($user);

    expect($weddings)->toHaveCount(1)
        ->and($weddings[0])->toBeInstanceOf(UserWeddingData::class)
        ->and($weddings[0]->toArray())->toBe([
            'slug' => 'lea-marc',
            'partnerOne' => 'Léa',
            'partnerTwo' => 'Marc',
            'date' => '2027-06-13',
            'pinRank' => null,
            'recentRank' => null, 'venue' => 'Cully, Lavaux',
        ]);
});

it('leaves names and date null while they are not set', function (): void {
    $user = User::factory()->create();
    memberOf($user, ['slug' => 'sans-nom']);

    expect(app(ListUserWeddings::class)($user)[0]->toArray())->toBe([
        'slug' => 'sans-nom',
        'partnerOne' => null,
        'partnerTwo' => null,
        'date' => null,
        'pinRank' => null,
        'recentRank' => null, 'venue' => null,
    ]);
});

it('sorts by date, weddings without a date last, then by slug', function (): void {
    $user = User::factory()->create();
    memberOf($user, ['slug' => 'zeta', 'wedding_date' => '2027-04-24']);
    memberOf($user, ['slug' => 'alpha', 'wedding_date' => '2027-06-13']);
    memberOf($user, ['slug' => 'beta']);
    memberOf($user, ['slug' => 'aaa']);
    memberOf($user, ['slug' => 'omega', 'wedding_date' => '2026-09-12']);

    $slugs = array_map(fn (UserWeddingData $wedding): string => $wedding->slug, app(ListUserWeddings::class)($user));

    expect($slugs)->toBe(['omega', 'zeta', 'alpha', 'aaa', 'beta']);
});

it('lists only the weddings of the given account, and nothing for a foreign account', function (): void {
    $mine = User::factory()->create();
    $foreign = User::factory()->create();
    memberOf($mine, ['slug' => 'mien', 'partner_one' => 'Léa']);
    memberOf($foreign, ['slug' => 'etranger', 'partner_one' => 'Zoé']);

    $slugs = fn (User $user): array => array_map(fn (UserWeddingData $wedding): string => $wedding->slug, app(ListUserWeddings::class)($user));

    expect($slugs($mine))->toBe(['mien'])
        ->and($slugs($foreign))->toBe(['etranger'])
        ->and($slugs(User::factory()->create()))->toBe([])
        ->and($slugs(User::factory()->platformAdmin()->create()))->toBe([]);
});
