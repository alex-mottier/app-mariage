<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Exceptions\WeddingSlugImmutable;
use App\Support\Tenancy\UnscopedWeddingQuery;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\TenantAB;
use Tests\Support\Tenancy\WeddingRows;

/*
 * A6 (relecture sécurité tâche 16) : la requête de base de `Wedding` est une liste d'autorisations. Lecture d'un mariage
 * désigné par slug ou id, écriture d'une instance par le modèle ; tout le reste est refusé, y compris ce qui change
 * la table, ajoute une sous-requête ou écrit en masse.
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->noteA, $this->noteB] = $this->ab->seed(fn (string $label) => Note::create(['body' => $label]));
    $this->ab->actAsA();
});

it('refuses these attacks on the weddings table', function (Closure $attack): void {
    $this->ab->assertBlocked($attack, UnscopedWeddingQuery::class);

    expect(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
})->with([
    'from another table, read' => fn () => Wedding::query()->from('tenancy_test_notes')->where('id', test()->noteB->id)->get(),
    'from another table, update' => fn () => Wedding::query()->from('tenancy_test_notes')->where('id', test()->noteB->id)->update(['body' => 'pwned']),
    'from with an alias' => fn () => Wedding::query()->from('weddings', 'w')->where('slug', 'alpha')->get(),
    'fromRaw' => fn () => Wedding::query()->fromRaw('tenancy_test_notes')->where('id', test()->noteB->id)->get(),
    'addSelect with a closure' => fn () => Wedding::query()->where('slug', 'alpha')->addSelect(['x' => fn ($q) => $q->from('tenancy_test_notes')->select('body')->limit(1)])->get(),
    'selectRaw with a sub-query' => fn () => Wedding::query()->where('slug', 'alpha')->selectRaw('(select body from tenancy_test_notes limit 1) as x')->get(),
    'select with a closure' => fn () => Wedding::query()->where('slug', 'alpha')->select(['slug', 'x' => fn ($q) => $q->from('tenancy_test_notes')->select('body')])->get(),
    'orderByRaw' => fn () => Wedding::query()->where('slug', 'alpha')->orderByRaw('(select 1)')->get(),
    'a join' => fn () => Wedding::query()->where('slug', 'alpha')->join('tenancy_test_notes', 'tenancy_test_notes.wedding_id', '=', 'weddings.id')->get(),
    'a raw where value' => fn () => Wedding::query()->where('slug', 'alpha')->where('id', '=', DB::raw('id'))->get(),
    'upsert renaming a slug' => fn () => Wedding::query()->upsert([['id' => test()->ab->b->id, 'slug' => 'pwned']], ['id'], ['slug']),
    'insertUsing a reserved slug' => fn () => Wedding::query()->insertUsing(['id', 'slug'], DB::table('weddings')->selectRaw("id, 'admin'")),
    'insertOrIgnore' => fn () => Wedding::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'slug' => 'admin']),
    'bulk insert' => fn () => Wedding::query()->insert(['id' => (string) Str::uuid7(), 'slug' => 'admin']),
    'mass update of one wedding' => fn () => Wedding::query()->where('slug', 'bravo')->update(['slug' => 'pwned']),
    'mass delete of one wedding' => fn () => Wedding::query()->where('slug', 'bravo')->delete(),
    'updateOrInsert' => fn () => Wedding::query()->updateOrInsert(['slug' => 'bravo'], ['slug' => 'pwned']),
    'truncate' => fn () => Wedding::query()->truncate(),
    'whereNotIn on the id' => fn () => Wedding::query()->whereNotIn('id', [test()->ab->a->id])->get(),
    'whereIn on the slug' => fn () => Wedding::query()->whereIn('slug', ['alpha', 'bravo'])->get(),
    'whereIn with a sub-query' => fn () => Wedding::query()->whereIn('id', fn ($q) => $q->from('weddings')->select('id'))->get(),
    'whereIn with a raw value' => fn () => Wedding::query()->whereIn('id', [DB::raw('id')])->get(),
    'whereIn with a non-string value' => fn () => Wedding::query()->whereIn('id', [1])->get(),
    'whereIn with an empty list' => fn () => Wedding::query()->whereIn('id', [])->get(),
    'whereIn with too many ids' => fn () => Wedding::query()->whereIn('id', array_map(fn (int $n): string => "id-{$n}", range(1, 201)))->get(),
    'whereIn combined with an or' => fn () => Wedding::query()->whereIn('id', [test()->ab->a->id])->orWhere('slug', '!=', 'x')->get(),
    'mass update of a named list' => fn () => Wedding::query()->whereIn('id', [test()->ab->b->id])->update(['slug' => 'pwned']),
    'mass delete of a named list' => fn () => Wedding::query()->whereIn('id', [test()->ab->b->id])->delete(),
]);

it('reads a named list of weddings by id (the shell reads the weddings of an account in one query)', function (): void {
    $found = Wedding::query()->whereIn('id', [test()->ab->a->id, test()->ab->b->id])->orderBy('slug')->get();

    expect($found->pluck('slug')->all())->toBe(['alpha', 'bravo']);
});

it('still reads, creates, updates and deletes one wedding through the model', function (): void {
    $wedding = Wedding::query()->where('slug', 'alpha')->firstOrFail();

    expect(Wedding::query()->where('slug', 'alpha')->exists())->toBeTrue()
        ->and(Wedding::query()->where('id', $wedding->id)->count())->toBe(1)
        ->and($wedding->fresh()->slug)->toBe('alpha');

    $created = Wedding::create(['slug' => 'charlie']);
    app(WeddingContext::class)->clear();
    app(WeddingContext::class)->set($created);
    $created->touch();
    $created->delete();

    expect(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
});

it('does not expose a way to lift the write guard through call forwarding (B6)', function (Closure $attack): void {
    $this->ab->assertBlocked($attack(), Exception::class);

    expect(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
})->with([
    'relation forwarding' => fn () => fn () => test()->noteA->wedding()->allowInstanceWrite()->orWhere('slug', 'bravo')->update(['updated_at' => '2000-01-01 00:00:00']),
    'newQueryWithoutRelationships' => fn () => fn () => test()->ab->a->newQueryWithoutRelationships()->allowInstanceWrite()->update(['updated_at' => '2000-01-01 00:00:00']),
    'newQueryWithoutRelationships, pin' => fn () => fn () => test()->ab->a->newQueryWithoutRelationships()->pinToWedding('x')->get(),
]);

it('refuses to write a Wedding instance that is not the wedding of the context (A9)', function (Closure $write): void {
    $charlie = Wedding::factory()->create(['slug' => 'charlie']);
    $forged = Wedding::factory()->make(['slug' => 'charlie']);
    $forged->setRawAttributes(['id' => $charlie->id, 'slug' => 'charlie'], true);
    $forged->exists = true;

    $this->ab->assertBlocked(fn () => $write()($forged), Exception::class);

    expect(WeddingRows::slugs())->toBe(['alpha', 'bravo', 'charlie']);
})->with([
    'delete' => fn () => fn (Wedding $w) => $w->delete(),
    'save' => fn () => function (Wedding $w): void {
        $w->updated_at = now()->addDay();
        $w->save();
    },
]);

it('refuses to update or delete a Wedding without a context', function (): void {
    app(WeddingContext::class)->clear();

    expect(fn () => $this->ab->a->forceFill(['updated_at' => now()->addDay()])->save())->toThrow(Exception::class)
        ->and(fn () => $this->ab->a->delete())->toThrow(Exception::class)
        ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
});

it('refuses a mass write from a model event of the instance being written (B7)', function (string $event, Closure $trigger): void {
    $listener = fn (Wedding $wedding) => $wedding->newQueryWithoutRelationships()->update(['updated_at' => '2031-01-01 00:00:00']);
    Wedding::{$event}($listener);

    try {
        $this->ab->assertBlocked(fn () => $trigger()($this->ab->a), UnscopedWeddingQuery::class);
    } finally {
        Wedding::getEventDispatcher()->forget("eloquent.{$event}: ".Wedding::class);
    }

    expect(DB::table('weddings')->where('updated_at', 'like', '2031%')->count())->toBe(0)
        ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
})->with([
    'updating' => ['updating', fn () => fn (Wedding $a) => $a->forceFill(['updated_at' => now()->addDay()])->save()],
    'creating' => ['creating', fn () => fn () => Wedding::create(['slug' => 'delta'])],
    'saving' => ['saving', fn () => fn (Wedding $a) => $a->forceFill(['updated_at' => now()->addDay()])->save()],
    'deleting' => ['deleting', fn () => fn (Wedding $a) => $a->delete()],
]);

it('does not expose the scope markers to call forwarding (m12)', function (Closure $attack): void {
    $this->ab->assertBlocked($attack(), BadMethodCallException::class);
})->with([
    'builder, markScoped' => fn () => fn () => Note::query()->markScoped(),
    'builder, forTrustedRowAccess' => fn () => fn () => Note::query()->forTrustedRowAccess(),
    'relation, markScoped' => fn () => fn () => test()->noteA->wedding()->markScoped(),
    'relation, forTrustedRowAccess' => fn () => fn () => test()->noteA->wedding()->forTrustedRowAccess(),
]);

it('does not leave the write authorisation readable once the row is written (m15)', function (string $event, Closure $trigger): void {
    $seen = [];
    $listener = function (Wedding $wedding) use (&$seen): void {
        $seen[] = (new ReflectionProperty(Wedding::class, 'authorizedQuery'))->getValue($wedding);
    };
    Wedding::{$event}($listener);

    try {
        $trigger()($this->ab->a);
    } finally {
        Wedding::getEventDispatcher()->forget("eloquent.{$event}: ".Wedding::class);
    }

    expect($seen)->toBe([null]);
})->with([
    'updated' => ['updated', fn () => fn (Wedding $a) => $a->forceFill(['updated_at' => now()->addDay()])->save()],
    'created' => ['created', fn () => fn () => Wedding::create(['slug' => 'delta'])],
]);

it('does not arm the insert authorisation during creating (R1)', function (): void {
    $seen = [];
    Wedding::creating(function (Wedding $wedding) use (&$seen): void {
        $armed = (new ReflectionProperty(Wedding::class, 'authorizedQuery'))->getValue($wedding);
        $seen[] = $armed;
        $query = $armed ?? (new ReflectionProperty(Wedding::class, 'insertQuery'))->getValue($wedding);

        if ($query !== null) {
            $query->where('slug', 'bravo')->update(['updated_at' => '2031-01-01 00:00:00']);
        }
    });

    try {
        expect(fn () => Wedding::create(['slug' => 'delta']))->toThrow(UnscopedWeddingQuery::class);
    } finally {
        Wedding::getEventDispatcher()->forget('eloquent.creating: '.Wedding::class);
    }

    expect($seen)->toBe([null])
        ->and(DB::table('weddings')->where('updated_at', 'like', '2031%')->count())->toBe(0)
        ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);
});

it('refuses the authorised builder of a listener that reuses it after the write (m15 replay)', function (): void {
    Wedding::updated(function (Wedding $wedding): void {
        $query = (new ReflectionProperty(Wedding::class, 'authorizedQuery'))->getValue($wedding);

        if ($query !== null) {
            $query->orWhere('slug', 'bravo')->update(['updated_at' => '2031-01-01 00:00:00']);
        }
    });

    try {
        $this->ab->a->forceFill(['updated_at' => now()->addDay()])->save();
    } finally {
        Wedding::getEventDispatcher()->forget('eloquent.updated: '.Wedding::class);
    }

    expect(DB::table('weddings')->where('updated_at', 'like', '2031%')->count())->toBe(0);
});

it('applies the single-use write authorisation and the immutable slug to increment and decrement (m16)', function (string $method, array $args): void {
    Schema::table('weddings', fn (Blueprint $table) => $table->unsignedInteger('visits')->default(0));
    $this->ab->a->refresh();

    expect(fn () => $this->ab->a->{$method}(...$args))->toThrow(WeddingSlugImmutable::class)
        ->and(WeddingRows::slugs())->toBe(['alpha', 'bravo']);

    $this->ab->a->increment('visits', 2);

    expect(DB::table('weddings')->where('slug', 'alpha')->value('visits'))->toBe(2)
        ->and((new ReflectionProperty(Wedding::class, 'authorizedQuery'))->getValue($this->ab->a))->toBeNull();
})->with([
    'increment' => ['increment', ['visits', 1, ['slug' => 'hacked']]],
    'decrement' => ['decrement', ['visits', 1, ['slug' => 'hacked']]],
    'incrementEach' => ['incrementEach', [['visits' => 1], ['slug' => 'hacked']]],
    'decrementEach' => ['decrementEach', [['visits' => 1], ['slug' => 'hacked']]],
    'increment, prefixed key' => ['increment', ['visits', 1, ['weddings.slug' => 'hacked']]],
    'increment, aliased key' => ['increment', ['visits', 1, ['x.slug' => 'hacked']]],
    'decrement, prefixed key' => ['decrement', ['visits', 1, ['weddings.slug' => 'hacked']]],
    'incrementEach, prefixed key' => ['incrementEach', [['visits' => 1], ['x.slug' => 'hacked']]],
    'decrementEach, prefixed key' => ['decrementEach', [['visits' => 1], ['weddings.slug' => 'hacked']]],
    'increment, other extra column' => ['increment', ['visits', 1, ['updated_at' => '2031-01-01 00:00:00']]],
    'increment of a prefixed slug column' => ['increment', ['weddings.slug', 1]],
]);

it('is final (m17)', function (): void {
    expect((new ReflectionClass(Wedding::class))->isFinal())->toBeTrue();
});
