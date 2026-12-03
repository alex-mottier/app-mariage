<?php

declare(strict_types=1);

use App\Support\Tenancy\UnscopedWeddingQuery;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingTables;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\TenantAB;

/*
 * m7 (relecture sécurité tâche 16) : le cache de `WeddingTables` ne survit pas à une requête ni à un job. Lié en `scoped`,
 * il est vidé comme `WeddingContext` (Octane à chaque requête, `queue:work` à chaque job).
 */

it('is forgotten with the other scoped services, so a new wedding_id column is seen', function (): void {
    $ab = TenantAB::fresh();
    $ab->seed(fn (string $label) => Note::create(['body' => $label]));
    $ab->actAsA();

    Schema::create('tenancy_test_late', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('note_id');
    });

    // Table sans wedding_id : la jointure est libre.
    expect(Note::query()->join('tenancy_test_late', 'tenancy_test_late.note_id', '=', 'tenancy_test_notes.id')->count())->toBe(0);

    Schema::table('tenancy_test_late', function (Blueprint $table): void {
        $table->uuid('wedding_id')->nullable();
    });

    // Fin de la requête ou du job : Octane et `queue:work` oublient les services `scoped`.
    app()->forgetScopedInstances();
    app(WeddingContext::class)->set($ab->a);

    expect(fn () => Note::query()->join('tenancy_test_late', 'tenancy_test_late.note_id', '=', 'tenancy_test_notes.id')->count())
        ->toThrow(UnscopedWeddingQuery::class);
});

it('is bound as scoped, never as a process-wide singleton', function (): void {
    expect(app()->isShared(WeddingTables::class))->toBeTrue();

    $first = app(WeddingTables::class);
    app()->forgetScopedInstances();

    expect(app(WeddingTables::class))->not->toBe($first);
});
