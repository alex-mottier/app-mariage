<?php

declare(strict_types=1);

use App\Support\Tenancy\UnscopedWeddingQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\Label;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\Tag;
use Tests\Support\Tenancy\TenantAB;

/*
 * `belongsToMany` d'un modèle de mariage (relectures tâche 16 : C1). Deux patrons :
 *   - pivot ordinaire (sans wedding_id) : `attach`/`detach`/`sync` marchent ;
 *   - pivot de mariage (avec wedding_id) : jointure `on pivot.wedding_id = related.wedding_id`, wedding_id écrit à l'attach.
 * `hasManyThrough` entre tables de mariage est refusé (message explicite).
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->noteA, $this->noteB] = $this->ab->seed(fn (string $label) => Note::create(['body' => $label]));
    [$this->tagA, $this->tagB] = $this->ab->seed(fn (string $label) => Tag::create(['note_id' => (string) Str::uuid7(), 'name' => "tag {$label}"]));
});

function pivotRows(string $table, TenantAB $ab, string $wedding): int
{
    return DB::table($table)->where('wedding_id', $ab->{$wedding}->id)->count();
}

describe('a pivot without wedding_id', function (): void {
    it('attaches, syncs and detaches', function (): void {
        $this->ab->actAsA();
        $note = $this->noteA;

        $note->plainTags()->attach($this->tagA->id);
        expect($note->plainTags()->pluck('name')->all())->toBe([$this->tagA->name]);

        $note->plainTags()->sync([]);
        expect($note->plainTags()->count())->toBe(0);

        $note->plainTags()->sync([$this->tagA->id]);
        $note->plainTags()->detach($this->tagA->id);
        expect($note->plainTags()->count())->toBe(0);
    });

    it('reads through with(), withCount() and whereHas()', function (): void {
        $this->ab->actAsA();
        $this->noteA->plainTags()->attach($this->tagA->id);

        $note = Note::query()->with('plainTags')->withCount('plainTags')->whereHas('plainTags')->firstOrFail();

        expect($note->plain_tags_count)->toBe(1)->and($note->plainTags)->toHaveCount(1);
    });
});

describe('a pivot with wedding_id', function (): void {
    it('writes the wedding of the context on attach, and reads, syncs and detaches', function (): void {
        $this->ab->actAsA();
        $this->noteA->tags()->attach($this->tagA->id);

        expect(pivotRows('tenancy_test_note_tag', $this->ab, 'a'))->toBe(1)
            ->and($this->noteA->tags()->pluck('name')->all())->toBe([$this->tagA->name]);

        $this->noteA->tags()->sync([]);
        expect($this->noteA->tags()->count())->toBe(0);

        $this->noteA->tags()->sync([$this->tagA->id]);
        $this->noteA->tags()->detach($this->tagA->id);
        expect(pivotRows('tenancy_test_note_tag', $this->ab, 'a'))->toBe(0);
    });

    it('reads through with(), withCount() and whereHas()', function (): void {
        $this->ab->actAsA();
        $this->noteA->tags()->attach($this->tagA->id);

        $note = Note::query()->with('tags')->withCount('tags')->whereHas('tags', fn ($q) => $q->where('name', $this->tagA->name))->firstOrFail();

        expect($note->tags_count)->toBe(1)->and($note->tags)->toHaveCount(1);
    });

    it('joins the pivot of a global related model by a where on the wedding', function (): void {
        $label = Label::create(['name' => 'global']);
        $this->ab->actAsA();
        $this->noteA->labels()->attach($label->id);

        expect(pivotRows('tenancy_test_note_label', $this->ab, 'a'))->toBe(1)
            ->and($this->noteA->labels()->pluck('name')->all())->toBe(['global']);
    });

    it('does not let A read, detach or sync the pivot rows of B', function (): void {
        $this->ab->inB(fn () => $this->noteB->tags()->attach($this->tagB->id));

        $this->ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->tags()->get());
        $this->ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->tags()->detach());
        $this->ab->assertBlocked(fn (TenantAB $ab) => $ab->victims()[0]->tags()->sync([]));
        $this->ab->assertBlocked(fn () => Note::query()->with('tags')->withCount('tags')->get());

        expect(pivotRows('tenancy_test_note_tag', $this->ab, 'b'))->toBe(1);
    });

    it('does not show a tag of B attached to a note of A, and writes the pivot in A', function (): void {
        $this->ab->assertBlocked(function (TenantAB $ab): array {
            $ab->inA(fn () => $this->noteA->tags()->attach($this->tagB->id));

            return $ab->inA(fn () => $this->noteA->tags()->get()->all());
        });

        expect(pivotRows('tenancy_test_note_tag', $this->ab, 'a'))->toBe(1)
            ->and($this->ab->inA(fn () => $this->noteA->tags()->count()))->toBe(0);
    });
});

describe('hasManyThrough between wedding tables', function (): void {
    it('is refused with a message that names the alternative', function (): void {
        $this->ab->actAsA();

        expect(fn () => $this->noteA->throughTags()->get())->toThrow(UnscopedWeddingQuery::class, 'hasManyThrough is not supported');
    });
});

describe('the wedding bound of a pivot survives an or from the caller (B4)', function (): void {
    beforeEach(function (): void {
        $this->label = Label::create(['name' => 'shared']);
        $this->ab->inB(function (): void {
            $this->noteB->tags()->attach($this->tagB->id);
            $this->noteB->labels()->attach($this->label->id);
        });
        $this->ab->inA(fn () => $this->noteA->labels()->attach($this->label->id));
    });

    it('does not read the pivot of B through orWhere on a global related model', function (): void {
        $this->ab->attackFromA(function (): array {
            return $this->noteA->labels()->orWhere('name', 'like', '%')->get()->all();
        });

        expect($this->ab->returned)->toHaveCount(1);
    });

    it('does not read the pivot of B through orWherePivot', function (): void {
        $this->ab->attackFromA(fn (): array => $this->noteA->labels()->orWherePivot('note_id', '!=', $this->noteA->id)->get()->all());

        expect($this->ab->returned)->toHaveCount(1);
    });

    it('does not read the pivot of B through newPivotQuery()->orWhere()', function (string $relation): void {
        $this->ab->attackFromA(fn (): array => $this->noteA->{$relation}()->newPivotQuery()->orWhere('note_id', '!=', $this->noteA->id)->get()->all());
    })->with(['tags', 'labels']);

    it('does not delete the pivot of B through newPivotQuery()->orWhere()->delete()', function (string $relation, string $table): void {
        $this->ab->attackFromA(fn () => $this->noteA->{$relation}()->newPivotQuery()->orWhere('note_id', '!=', $this->noteA->id)->delete());

        expect(pivotRows($table, $this->ab, 'b'))->toBe(1);
    })->with([['tags', 'tenancy_test_note_tag'], ['labels', 'tenancy_test_note_label']]);

    it('does not read the pivot of B through cursor(), lazy() or toSql() (B5)', function (string $relation, string $read): void {
        $this->ab->attackFromA(function () use ($relation, $read): array {
            $query = $this->noteA->{$relation}()->newPivotQuery()->orWhere('note_id', '!=', $this->noteA->id);

            return match ($read) {
                'cursor' => iterator_to_array($query->cursor(), false),
                'lazy' => $query->lazy()->all(),
                'toSql' => [$query->toSql(), $query->getBindings()],
            };
        });
    })->with([
        ['tags', 'cursor'], ['labels', 'cursor'], ['tags', 'lazy'], ['labels', 'lazy'], ['tags', 'toSql'],
    ]);

    it('does not read the pivot of B through a sub-query built on the pivot (B5)', function (Closure $attack): void {
        $this->ab->attackFromA($attack());

        // Le SQL compilé est valide (une erreur SQL ne doit pas passer pour un refus) et ne rend que A.
        expect($this->ab->thrown)->toBeNull();
    })->with([
        'addSelect' => fn () => fn () => Note::query()->addSelect(['x' => test()->noteA->tags()->newPivotQuery()->select('tag_id')->orWhere('note_id', '!=', test()->noteA->id)->limit(1)])->get(),
        'whereIn' => fn () => fn () => Note::query()->whereIn('id', test()->noteA->tags()->newPivotQuery()->select('note_id')->orWhere('note_id', '!=', test()->noteA->id))->get(),
        'whereExists' => fn () => fn () => Note::query()->whereExists(test()->noteA->tags()->newPivotQuery()->orWhere('note_id', '!=', test()->noteA->id))->get(),
        'union' => fn () => fn () => Note::query()->select('id')->union(test()->noteA->tags()->newPivotQuery()->select('note_id')->orWhere('note_id', '!=', test()->noteA->id))->get(),
    ]);

    it('does not update the pivot of B through newPivotQuery()->orWhere()->update()', function (): void {
        $this->ab->attackFromA(fn () => $this->noteA->labels()->newPivotQuery()->orWhere('note_id', '!=', $this->noteA->id)->update(['label_id' => '01a23d35-0000-7000-8000-000000000000']));

        expect(DB::table('tenancy_test_note_label')->where('wedding_id', $this->ab->b->id)->value('label_id'))->toBe($this->label->id);
    });
});

describe('whereHas and withCount on a wedding pivot to a global model (m9)', function (): void {
    it('count only the pivot rows of the wedding in context', function (): void {
        $label = Label::create(['name' => 'shared']);
        $this->ab->inA(fn () => $this->noteA->labels()->attach($label->id));
        $this->ab->inB(fn () => $this->noteB->labels()->attach($label->id));

        $this->ab->actAsA();
        $notes = Note::query()->withCount('labels')->whereHas('labels', fn ($q) => $q->where('name', 'shared'))->get();

        expect($notes)->toHaveCount(1)->and($notes[0]->labels_count)->toBe(1)->and($notes[0]->id)->toBe($this->noteA->id);
    });

    it('does not let a hand-made sub-query read the pivot without the bound', function (): void {
        $this->ab->assertBlocked(fn () => Note::query()->whereIn('id', fn ($q) => $q->select('note_id')->from('tenancy_test_note_label'))->get(), Exception::class);
    });
});
