<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;
use Tests\Support\Tenancy\Note;

beforeEach(function (): void {

    $this->a = Wedding::factory()->create(['slug' => 'alpha']);
    $this->b = Wedding::factory()->create(['slug' => 'bravo']);
    $this->context = app(WeddingContext::class);

    $this->noteA = $this->context->run($this->a, fn () => Note::create(['body' => 'A']));
    $this->noteB = $this->context->run($this->b, fn () => Note::create(['body' => 'B']));
});

it('throws on any query without a wedding context', function (string $operation): void {
    $run = match ($operation) {
        'get' => fn () => Note::query()->get(),
        'all' => fn () => Note::all(),
        'count' => fn () => Note::query()->count(),
        'find' => fn () => Note::find('00000000-0000-7000-8000-000000000000'),
        'first' => fn () => Note::query()->where('body', 'A')->first(),
        'exists' => fn () => Note::query()->exists(),
        'relation' => fn () => Wedding::query()->where('slug', 'alpha')->firstOrFail()->hasMany(Note::class)->get(),
    };

    expect($run)->toThrow(MissingWeddingContext::class);
})->with(['get', 'all', 'count', 'find', 'first', 'exists', 'relation']);

it('refuses to create a row without a wedding context', function (): void {
    expect(fn () => Note::create(['body' => 'orphan']))->toThrow(MissingWeddingContext::class);
});

it('only sees the rows of the current wedding', function (): void {
    $this->context->set($this->a);

    expect(Note::query()->pluck('body')->all())->toBe(['A'])
        ->and(Note::find($this->noteB->id))->toBeNull()
        ->and(Note::query()->whereKey($this->noteB->id)->exists())->toBeFalse();

    $this->context->clear();
    $this->context->set($this->b);

    expect(Note::query()->pluck('body')->all())->toBe(['B']);
});

it('keeps the scope when the query uses an or-where', function (): void {
    $this->context->set($this->a);

    expect(Note::query()->where('body', 'nothing')->orWhere('body', 'B')->count())->toBe(0);
});

it('fills wedding_id from the context on creation', function (): void {
    $this->context->set($this->a);

    expect(Note::create(['body' => 'new'])->wedding_id)->toBe($this->a->id);
});

it('does not let wedding_id be mass-assigned to another wedding', function (): void {
    $this->context->set($this->a);

    // `wedding_id` n'est pas fillable : la valeur est ignorée, le contexte s'applique.
    $note = Note::create(['body' => 'x', 'wedding_id' => $this->b->id]);

    expect($note->wedding_id)->toBe($this->a->id);
});

it('refuses an explicit wedding_id that is not the current wedding', function (): void {
    $this->context->set($this->a);

    $note = new Note(['body' => 'x']);
    $note->wedding_id = $this->b->id;

    expect(fn () => $note->save())->toThrow(WeddingContextMismatch::class);
});

it('refuses to move a row to another wedding', function (): void {
    $this->context->set($this->a);

    $note = Note::query()->firstOrFail();
    $note->wedding_id = $this->b->id;

    expect(fn () => $note->save())->toThrow(WeddingContextMismatch::class);
});

it('exposes the owning wedding', function (): void {
    $this->context->set($this->a);

    expect(Note::query()->firstOrFail()->wedding->is($this->a))->toBeTrue();
});

it('does not scope the wedding model itself', function (): void {
    $this->context->set($this->a);

    expect(Wedding::query()->where('slug', 'bravo')->exists())->toBeTrue();
});
