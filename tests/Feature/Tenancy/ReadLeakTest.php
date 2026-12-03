<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\UnscopedWeddingQuery;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\Tag;
use Tests\Support\Tenancy\TenantAB;

/*
 * Fuites en **lecture** de A vers B (relectures sécurité de la tâche 16 : B2, A1, A2, A3). `TenantAB` échoue si la valeur
 * renvoyée par l'attaque contient une donnée de B ; `assertBlocked($attack, $exception)` exige en plus un refus.
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->noteA, $this->noteB] = $this->ab->seed(fn (string $label) => Note::create(['body' => $label]));
    [$this->tagA, $this->tagB] = $this->ab->seed(fn (string $label) => Tag::create(['note_id' => (string) Str::uuid7(), 'name' => "tag {$label}"]));
});

describe('sub-queries that are not scoped Eloquent builders (B2)', function (): void {
    it('refuses a closure or raw builder as a sub-query on a wedding table', function (Closure $attack): void {
        $this->ab->assertBlocked($attack, UnscopedWeddingQuery::class);
    })->with([
        'addSelect, closure' => fn (TenantAB $ab) => Note::query()->addSelect(['x' => fn ($q) => $q->from('tenancy_test_notes as n2')->select('body')->where('n2.wedding_id', $ab->b->id)->limit(1)])->get(),
        'selectSub, closure' => fn () => Note::query()->selectSub(fn ($q) => $q->from('tenancy_test_tags')->select('name')->limit(1), 'x')->get(),
        'union, closure' => fn () => Note::query()->union(fn ($q) => $q->from('tenancy_test_notes'))->get(),
        'unionAll, closure' => fn () => Note::query()->unionAll(fn ($q) => $q->from('tenancy_test_notes'))->get(),
        'whereExists, closure (oracle)' => fn (TenantAB $ab) => Note::query()->whereExists(fn ($q) => $q->from('tenancy_test_notes as n2')->where('n2.body', $ab->victims()[0]->body))->count(),
        'whereNotExists, closure' => fn () => Note::query()->whereNotExists(fn ($q) => $q->from('tenancy_test_tags'))->count(),
        'whereIn, closure' => fn () => Note::query()->whereIn('id', fn ($q) => $q->from('tenancy_test_notes')->select('id'))->get(),
        'where, sub-select closure' => fn () => Note::query()->where('body', '=', fn ($q) => $q->from('tenancy_test_notes')->select('body')->limit(1))->get(),
        'orderBy, closure' => fn () => Note::query()->orderBy(fn ($q) => $q->from('tenancy_test_tags')->select('name')->limit(1))->get(),
        'fromSub' => fn () => Note::query()->fromSub(Note::query()->select('id'), 'tenancy_test_notes')->get(),
        'from, another table' => fn () => Note::query()->from('tenancy_test_tags')->get(),
        'from, raw' => fn () => Note::query()->fromRaw('tenancy_test_tags')->get(),
        'a raw query builder as a sub-query' => fn () => Note::query()->whereIn('id', Note::query()->getModel()->getConnection()->table('tenancy_test_notes')->select('id'))->get(),
        'a model without the scope as a sub-query' => fn () => Note::query()->whereIn('id', (new Note)->newModelQuery()->select('id'))->get(),
        'a sub-query nested in a closure' => fn () => Note::query()->whereExists(fn ($q) => $q->from('tenancy_test_labels')->whereExists(fn ($r) => $r->from('tenancy_test_notes')))->count(),
    ]);

    it('still accepts a scoped Eloquent builder, a plain table and a relation sub-query', function (): void {
        $this->ab->actAsA();

        $ids = Note::query()->whereIn('id', Note::query()->select('id'))->pluck('body')->all();
        $union = Note::query()->select('body')->union(Note::query()->select('body')->where('body', 'nothing'))->pluck('body')->all();
        $exists = Note::query()->whereExists(fn ($q) => $q->from('tenancy_test_labels'))->count();
        $sub = Note::query()->addSelect(['tags' => Tag::query()->selectRaw('count(*)')])->get();

        expect($ids)->toBe(['A'])->and($union)->toBe(['A'])->and($exists)->toBe(0)->and($sub)->toHaveCount(1);
    });
});

describe('SQL that closes the scope early (A3)', function (): void {
    it('keeps the scope when a raw clause carries an or', function (Closure $attack): void {
        $this->ab->assertBlocked($attack);
    })->with([
        'whereRaw' => fn () => Note::query()->whereRaw('1=1 or 1=1')->get(),
        'orWhereRaw' => fn () => Note::query()->where('body', 'nothing')->orWhereRaw('1=1')->get(),
        'an Expression as the column' => fn () => Note::query()->where(new Expression('1=1 or 1'), '=', 1)->get(),
        'an or after the first clause' => fn () => Note::query()->where('body', 'x')->orWhere('body', 'like', '%')->get(),
    ]);

    it('returns only the rows of A for those queries', function (): void {
        $this->ab->actAsA();

        expect(Note::query()->whereRaw('1=1 or 1=1')->pluck('body')->all())->toBe(['A'])
            ->and(Note::query()->where(new Expression('1=1 or 1'), '=', 1)->count())->toBe(1);
    });
});

describe('joins that are not exactly bound to the wedding (A2)', function (): void {
    it('refuses anything but an equality of wedding_id between the two tables', function (Closure $attack): void {
        $this->ab->assertBlocked($attack, UnscopedWeddingQuery::class);
    })->with([
        'not equal' => fn () => Note::query()->join('tenancy_test_tags', 'tenancy_test_tags.wedding_id', '!=', 'tenancy_test_notes.wedding_id')->get(),
        'the same column on both sides' => fn () => Note::query()->join('tenancy_test_tags', 'tenancy_test_tags.wedding_id', '=', 'tenancy_test_tags.wedding_id')->get(),
        'an orOn' => fn () => Note::query()->join('tenancy_test_tags', fn ($join) => $join->on('tenancy_test_tags.wedding_id', '=', 'tenancy_test_notes.wedding_id')->orOn('tenancy_test_tags.id', '=', 'tenancy_test_notes.id'))->get(),
        'a greater than' => fn () => Note::query()->join('tenancy_test_tags', 'tenancy_test_tags.wedding_id', '>', 'tenancy_test_notes.wedding_id')->get(),
        'weddings, not equal' => fn () => Note::query()->join('weddings', 'weddings.id', '!=', 'tenancy_test_notes.wedding_id')->get(),
        'weddings, on another column' => fn () => Note::query()->join('weddings', 'weddings.id', '=', 'tenancy_test_notes.id')->get(),
        'wedding_id on one side only' => fn () => Note::query()->join('tenancy_test_tags', 'tenancy_test_tags.note_id', '=', 'tenancy_test_notes.wedding_id')->get(),
        'a nested on' => fn () => Note::query()->join('tenancy_test_tags', fn ($join) => $join->on(fn ($j) => $j->on('tenancy_test_tags.wedding_id', '=', 'tenancy_test_notes.wedding_id')))->get(),
        'a where instead of an on' => fn () => Note::query()->joinWhere('tenancy_test_tags', 'tenancy_test_tags.wedding_id', '=', 'tenancy_test_notes.wedding_id')->get(),
    ]);

    it('accepts the exact equality, with other conditions combined by and', function (): void {
        $this->ab->actAsA();

        $rows = Note::query()
            ->join('tenancy_test_tags', fn ($join) => $join
                ->on('tenancy_test_tags.wedding_id', '=', 'tenancy_test_notes.wedding_id')
                ->on('tenancy_test_tags.note_id', '=', 'tenancy_test_notes.id'))
            ->join('weddings', 'weddings.id', '=', 'tenancy_test_notes.wedding_id')
            ->pluck('weddings.slug')->all();

        expect($rows)->toBe([]);
    });
});

describe('a Wedding instance reads every wedding (A1)', function (): void {
    it('refuses a listing of weddings', function (Closure $attack): void {
        $this->ab->assertBlocked($attack, UnscopedWeddingQuery::class);
    })->with([
        'instance query()' => fn (TenantAB $ab) => $ab->a->query()->pluck('slug'),
        'instance where()' => fn (TenantAB $ab) => $ab->a->where('slug', 'like', '%')->get(),
        'query()->get()' => fn () => Wedding::query()->get(),
        'all()' => fn () => Wedding::all(),
        'a related model' => fn (TenantAB $ab) => $ab->a->hasMany(Note::class)->getRelated()->wedding()->getRelated()->query()->get(),
        'a list of slugs' => fn () => Wedding::query()->whereIn('slug', ['alpha', 'bravo'])->get(),
        'or between two slugs' => fn () => Wedding::query()->where('slug', 'alpha')->orWhere('slug', 'bravo')->get(),
        'count' => fn () => Wedding::query()->count(),
        'mass update' => fn () => Wedding::query()->update(['updated_at' => now()]),
        'mass delete' => fn () => Wedding::query()->delete(),
    ]);

    it('still finds one wedding by its slug or id', function (): void {
        expect(Wedding::query()->where('slug', 'alpha')->first()?->slug)->toBe('alpha')
            ->and(Wedding::query()->find($this->ab->b->id)?->slug)->toBe('bravo')
            ->and(Wedding::query()->where('slug', 'alpha')->exists())->toBeTrue()
            ->and(Wedding::query()->firstOrCreate(['slug' => 'alpha'])->slug)->toBe('alpha');
    });
});
