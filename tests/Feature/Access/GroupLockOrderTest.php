<?php

declare(strict_types=1);

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\Actions\CreateGroupWithPeople;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Actions\CreatePerson;
use App\Domains\Guests\Public\Actions\UpdateHousehold;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use App\Domains\Guests\Public\Data\PersonInput;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 55b2a (relecture sécurité, A1) : un seul ordre de verrous consultatifs par mariage sur tous les chemins qui
 * créent un groupe, `guests` > `team` > `groups`. Deux chemins qui prendraient `team` et `groups` dans l'ordre inverse
 * s'interbloqueraient (40P01). On relève l'ordre de première prise ; reprendre un verrou déjà tenu ne bloque jamais.
 */

/**
 * @return list<string> noms des verrous du mariage, dans l'ordre où ils sont pris pour la première fois
 */
function lockOrderOf(Closure $work): array
{
    $names = [];

    DB::listen(function ($query) use (&$names): void {
        if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
            $names[] = (string) preg_replace('/^wedding:[^:]+:/', '', (string) $query->bindings[0]);
        }
    });

    $work();

    return array_values(array_unique($names));
}

beforeEach(function (): void {
    $this->withoutVite();
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $this->user = Membership::factory()->create()->user;
    $this->ab->actAsA();
})->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory locks need PostgreSQL (make test-pg).');

it('takes guests, then team, then groups when UpdateHousehold creates a group for a new member', function (): void {
    $id = app(CreateHousehold::class)(new HouseholdInput('Famille Martin', null, null, [new HouseholdMemberInput(null, 'Marie', 'Martin', PersonKind::Adult, null, null)]), $this->user);
    $marie = Household::query()->findOrFail($id)->people()->firstOrFail();

    $order = lockOrderOf(fn () => app(UpdateHousehold::class)($this->user, $id, new HouseholdInput('Famille Martin', null, null, [
        new HouseholdMemberInput($marie->id, 'Marie', 'Martin', PersonKind::Adult, null, null),
        new HouseholdMemberInput(null, 'Paul', 'Martin', PersonKind::Adult, null, null, [], ['Cousins']),
    ], [$marie->id])));

    expect($order)->toBe(['guests', 'team', 'groups']);
});

it('takes team, then groups when CreateGroupWithPeople creates a group', function (): void {
    $personId = Person::factory()->create()->id;

    $order = lockOrderOf(fn () => app(CreateGroupWithPeople::class)($this->user, 'Cousins', [$personId]));

    expect($order)->toBe(['team', 'groups']);
});

it('takes guests, then team, then groups when CreatePerson creates a group', function (): void {
    $order = lockOrderOf(fn () => app(CreatePerson::class)($this->user, new PersonInput('Marie', 'Martin', PersonKind::Adult, null, null, null, [], ['Cousins'])));

    expect($order)->toBe(['guests', 'team', 'groups']);
});

it('takes guests, then team, then groups when CreateHousehold creates a group', function (): void {
    $order = lockOrderOf(fn () => app(CreateHousehold::class)(new HouseholdInput('Famille Roux', null, null, [
        new HouseholdMemberInput(null, 'Léa', 'Roux', PersonKind::Adult, null, null, [], ['Cousins']),
    ]), $this->user));

    expect($order)->toBe(['guests', 'team', 'groups']);
});
