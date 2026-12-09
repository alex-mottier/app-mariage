<?php

declare(strict_types=1);

use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 25 (m60) : le plafond d'invités se contrôle sous un verrou consultatif PostgreSQL pris **par mariage**. Le verrou
 * ne s'observe que sur PostgreSQL (`make test-pg`) : on tente de le prendre depuis une seconde connexion.
 */

/** Tente de prendre le verrou du mariage depuis une autre connexion : `false` s'il est déjà tenu. */
function lockIsFree(string $weddingId, string $name): bool
{
    config(['database.connections.pgsql_probe' => config('database.connections.pgsql')]);
    DB::purge('pgsql_probe');

    $rows = DB::connection('pgsql_probe')->select(
        'select pg_try_advisory_xact_lock(hashtextextended(?, 0)) as free',
        [SerializedPerWedding::resource($weddingId, $name)],
    );

    return (bool) $rows[0]->free;
}

it('runs the work in a transaction and returns its result', function (): void {
    TenantAB::fresh()->actAsA();
    $level = null;

    $result = app(SerializedPerWedding::class)('guests', function () use (&$level): string {
        $level = DB::transactionLevel();

        return 'done';
    });

    expect($result)->toBe('done')
        ->and($level)->toBeGreaterThanOrEqual(1);
});

it('rolls everything back when the work throws', function (): void {
    TenantAB::fresh()->actAsA();

    try {
        app(SerializedPerWedding::class)('guests', function (): void {
            DB::table('cache')->insert(['key' => 'k', 'value' => 'v', 'expiration' => 1]);

            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('cache')->where('key', 'k')->exists())->toBeFalse();
});

it('refuses to run without a wedding context (fail closed)', function (): void {
    expect(fn () => app(SerializedPerWedding::class)('guests', fn (): null => null))->toThrow(MissingWeddingContext::class);
});

it('names the lock after the wedding and the resource', function (): void {
    expect(SerializedPerWedding::resource('w1', 'guests'))->toBe('wedding:w1:guests')
        ->and(SerializedPerWedding::resource('w1', 'guests'))->not->toBe(SerializedPerWedding::resource('w2', 'guests'))
        ->and(SerializedPerWedding::resource('w1', 'guests'))->not->toBe(SerializedPerWedding::resource('w1', 'other'));
});

it('holds the lock of its own wedding, and only that one, while the work runs', function (): void {
    $ab = TenantAB::fresh();
    $ab->actAsA();
    $seen = [];

    app(SerializedPerWedding::class)('guests', function () use ($ab, &$seen): void {
        $seen['own'] = lockIsFree($ab->a->id, 'guests');
        $seen['other wedding'] = lockIsFree($ab->b->id, 'guests');
        $seen['other resource'] = lockIsFree($ab->a->id, 'other');
    });

    expect($seen)->toBe(['own' => false, 'other wedding' => true, 'other resource' => true]);
})->skip(fn (): bool => DB::connection()->getDriverName() !== 'pgsql', 'The advisory lock needs PostgreSQL (make test-pg).');
