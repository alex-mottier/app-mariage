<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 32d (A1, m170) : l'unicité de `plus_one_of` ne compte que les lignes vivantes. Un +1 supprimé en douceur ne bloque plus le
 * suivant ; deux +1 vivants pour la même personne restent refusés par la base. La migration se rejoue dans les deux sens.
 */

const PLUS_ONE_INDEX_MIGRATION = 'database/migrations/2026_12_12_120000_make_people_plus_one_of_unique_partial.php';

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    $this->ab->actAsA();
    $household = Household::factory()->create();
    $this->bringer = Person::factory()->create(['household_id' => $household->id, 'plus_one_allowed' => true]);
    // Dans un savepoint : sous PostgreSQL, une violation d'unicité casserait sinon toute la transaction du test.
    $this->plusOne = fn (): Person => DB::transaction(fn (): Person => Person::factory()->create(['household_id' => $household->id, 'plus_one_of' => $this->bringer->id]));
});

it('lets a new plus-one in once the previous one is soft-deleted, and refuses two living ones', function (): void {
    ($this->plusOne)()->delete();

    $second = ($this->plusOne)();

    expect($second->plus_one_of)->toBe($this->bringer->id)
        ->and(fn () => ($this->plusOne)())->toThrow(QueryException::class);
});

it('rolls the migration back and forward without losing the rule', function (): void {
    ($this->plusOne)()->delete();

    Artisan::call('migrate:rollback', ['--path' => PLUS_ONE_INDEX_MIGRATION, '--force' => true]);
    $this->ab->actAsA();

    expect(Person::withTrashed()->where('plus_one_of', $this->bringer->id)->count())->toBe(0)
        ->and(fn () => ($this->plusOne)())->not->toThrow(QueryException::class)
        ->and(fn () => ($this->plusOne)())->toThrow(QueryException::class);

    Artisan::call('migrate', ['--path' => PLUS_ONE_INDEX_MIGRATION, '--force' => true]);
    $this->ab->actAsA();

    Person::query()->where('plus_one_of', $this->bringer->id)->first()->delete();

    expect(fn () => ($this->plusOne)())->not->toThrow(QueryException::class);
});
