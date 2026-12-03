<?php

declare(strict_types=1);

use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\UnscopedWeddingQuery;
use App\Support\Tenancy\WeddingContextMismatch;
use App\Support\Tenancy\WeddingScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\SoftNote;
use Tests\Support\Tenancy\Tag;
use Tests\Support\Tenancy\TenantAB;

/*
 * Rejeu A→B des contournements prouvés du trait `BelongsToWedding` (relecture sécurité tâche 14, A3 ; S5). Chaque cas
 * tourne dans le contexte de A contre une ligne de B ; `TenantAB::attackFromA()` vérifie que B est intact. Les
 * protections sont à l'exécution (builder dédié, trait) ; le test d'archi (tests/Arch/TenantBypassTest.php) les double.
 */

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->noteA, $this->noteB] = $this->ab->seed(fn (string $label) => Note::create(['body' => $label]));
});

/**
 * @param  class-string<Throwable>  $exception
 */
function expectBlocked(TenantAB $ab, Closure $attack, string $exception): void
{
    $ab->attackFromA($attack);

    expect($ab->thrown)->toBeInstanceOf($exception, 'the attack was not refused: '.($ab->thrown === null ? 'no exception' : $ab->thrown::class.': '.$ab->thrown->getMessage()));
}

describe('removing the scope', function (): void {
    it('refuses withoutGlobalScope (singular) and withoutGlobalScopes', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, UnscopedWeddingQuery::class);
    })->with([
        'singular, by class' => fn () => Note::query()->withoutGlobalScope(WeddingScope::class)->get(),
        'singular, by instance' => fn () => Note::query()->withoutGlobalScope(new WeddingScope)->get(),
        'all scopes' => fn () => Note::query()->withoutGlobalScopes()->get(),
        'a list that contains it' => fn () => Note::query()->withoutGlobalScopes([WeddingScope::class])->get(),
        'newQueryWithoutScope' => fn () => (new Note)->newQueryWithoutScope(WeddingScope::class)->get(),
    ]);

    it('still allows removing another scope', function (): void {
        $this->ab->actAsA();

        $soft = SoftNote::query()->withoutGlobalScope(SoftDeletingScope::class)->pluck('body')->all();

        expect($soft)->toBe(['A']);
    });

    it('refuses to read through a query that never had the scope', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, UnscopedWeddingQuery::class);
    })->with([
        'newModelQuery' => fn () => (new Note)->newModelQuery()->get(),
        'newModelQuery, find' => fn (TenantAB $ab) => (new Note)->newModelQuery()->find($ab->victims()[0]->getKey()),
        'getQuery' => fn () => Note::query()->getQuery()->get(),
        'getQuery, first' => fn () => Note::query()->getQuery()->first(),
        'getQuery, exists' => fn () => Note::query()->getQuery()->exists(),
        'getQuery, count' => fn () => Note::query()->getQuery()->count(),
        'getQuery, cursor' => fn () => iterator_to_array(Note::query()->getQuery()->cursor()),
        'getQuery, pluck' => fn () => Note::query()->getQuery()->pluck('body'),
    ]);

    it('keeps toBase() scoped', function (): void {
        $this->ab->actAsA();

        expect(Note::query()->toBase()->pluck('body')->all())->toBe(['A']);
    });

    it('keeps refresh() and fresh() inside the wedding', function (): void {
        $this->ab->attackFromA(fn (TenantAB $ab) => $ab->victims()[0]->refresh());

        expect($this->ab->thrown)->toBeInstanceOf(ModelNotFoundException::class);

        $this->ab->actAsA();

        expect($this->ab->victims()[0]->fresh())->toBeNull();
    });
});

describe('writing without the model events', function (): void {
    it('refuses saveQuietly and createQuietly into another wedding', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, WeddingContextMismatch::class);
    })->with([
        'insert with wedding_id of B' => function (TenantAB $ab): void {
            $note = new Note(['body' => 'x']);
            $note->wedding_id = $ab->b->id;
            $note->saveQuietly();
        },
        'update of a row of B' => function (TenantAB $ab): void {
            $victim = $ab->victims()[0];
            $victim->body = 'hacked';
            $victim->saveQuietly();
        },
        'move a row of A to B' => function (TenantAB $ab): void {
            $ab->inA(fn () => Note::query()->firstOrFail())->forceFill(['wedding_id' => $ab->b->id])->saveQuietly();
        },
        'delete a row of B' => fn (TenantAB $ab) => $ab->victims()[0]->deleteQuietly(),
    ]);

    it('creates quietly in the wedding of the context, never anywhere else', function (): void {
        $this->ab->actAsA();

        $quiet = Note::query()->createQuietly(['body' => 'quiet']);
        $withoutEvents = Note::withoutEvents(fn () => Note::create(['body' => 'silent']));

        expect($quiet->wedding_id)->toBe($this->ab->a->id)
            ->and($withoutEvents->wedding_id)->toBe($this->ab->a->id);
    });

    it('refuses to write without a context, even quietly', function (): void {
        $note = new Note(['body' => 'x']);

        expect(fn () => $note->saveQuietly())->toThrow(MissingWeddingContext::class);
    });
});

describe('bulk writes', function (): void {
    it('refuses insert, insertOrIgnore, insertGetId and upsert into another wedding', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, WeddingContextMismatch::class);
    })->with([
        'insert' => fn (TenantAB $ab) => Note::query()->insert(['id' => (string) Str::uuid7(), 'wedding_id' => $ab->b->id, 'body' => 'x']),
        'insert, several rows' => fn (TenantAB $ab) => Note::query()->insert([
            ['id' => (string) Str::uuid7(), 'body' => 'ok'],
            ['id' => (string) Str::uuid7(), 'wedding_id' => $ab->b->id, 'body' => 'x'],
        ]),
        'insertOrIgnore' => fn (TenantAB $ab) => Note::query()->insertOrIgnore(['id' => (string) Str::uuid7(), 'wedding_id' => $ab->b->id, 'body' => 'x']),
        'insertGetId' => fn (TenantAB $ab) => Note::query()->insertGetId(['id' => (string) Str::uuid7(), 'wedding_id' => $ab->b->id, 'body' => 'x']),
        'upsert with the wedding of B' => fn (TenantAB $ab) => Note::query()->upsert(
            ['id' => $ab->victims()[0]->getKey(), 'wedding_id' => $ab->b->id, 'body' => 'pwned'],
            ['wedding_id', 'id'],
            ['body'],
        ),
    ]);

    it('refuses an upsert that could move or overwrite a row of another wedding', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, UnscopedWeddingQuery::class);
    })->with([
        'the original replay: id of B, wedding_id of A, updating wedding_id' => fn (TenantAB $ab) => Note::query()->upsert(
            ['id' => $ab->victims()[0]->getKey(), 'wedding_id' => $ab->a->id, 'body' => 'pwned'],
            ['id'],
            ['wedding_id', 'body'],
        ),
        'conflict target without wedding_id' => fn (TenantAB $ab) => Note::query()->upsert(
            ['id' => $ab->victims()[0]->getKey(), 'body' => 'pwned'],
            ['id'],
            ['body'],
        ),
        'wedding_id among the updated columns' => fn (TenantAB $ab) => Note::query()->upsert(
            ['id' => (string) Str::uuid7(), 'body' => 'x'],
            ['wedding_id', 'id'],
            ['wedding_id'],
        ),
        'insertUsing' => fn () => Note::query()->insertUsing(['id', 'wedding_id', 'body'], Note::query()->toBase()),
        'truncate' => fn () => Note::query()->truncate(),
    ]);

    it('does not overwrite a row of B by its primary key, even with the wedding of A', function (): void {
        // Savepoint : sur PostgreSQL, une violation de clé annule la transaction du test sans lui.
        $this->ab->attackFromA(fn (TenantAB $ab) => DB::transaction(fn () => Note::query()->upsert(
            ['id' => $ab->victims()[0]->getKey(), 'wedding_id' => $ab->a->id, 'body' => 'pwned'],
            ['wedding_id', 'id'],
            ['body'],
        )));

        expect($this->ab->thrown)->toBeInstanceOf(QueryException::class);
    });

    it('writes into the wedding of the context when wedding_id is omitted', function (): void {
        $this->ab->actAsA();
        $id = (string) Str::uuid7();

        Note::query()->insert(['id' => $id, 'body' => 'bulk']);
        Note::query()->upsert(['id' => $id, 'body' => 'bulk 2'], ['wedding_id', 'id'], ['body']);

        $row = Note::query()->findOrFail($id);

        expect($row->wedding_id)->toBe($this->ab->a->id)->and($row->body)->toBe('bulk 2');
    });

    it('refuses a mass update that touches wedding_id', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, UnscopedWeddingQuery::class);
    })->with([
        'update' => fn (TenantAB $ab) => Note::query()->update(['wedding_id' => $ab->b->id]),
        'update, qualified column' => fn (TenantAB $ab) => Note::query()->update(['tenancy_test_notes.wedding_id' => $ab->b->id]),
        'update, with other columns' => fn (TenantAB $ab) => Note::query()->where('body', 'A')->update(['body' => 'x', 'wedding_id' => $ab->b->id]),
        'increment, extra column' => fn (TenantAB $ab) => Note::query()->increment('id', 1, ['wedding_id' => $ab->b->id]),
        'updateOrInsert' => fn (TenantAB $ab) => Note::query()->toBase()->updateOrInsert(['body' => 'A'], ['wedding_id' => $ab->b->id]),
    ]);

    it('keeps a mass update of other columns inside the wedding', function (): void {
        $this->ab->actAsA();

        expect(Note::query()->update(['body' => 'edited']))->toBe(1);

        $this->ab->assertBIntact();
    });

    it('keeps a mass delete inside the wedding', function (): void {
        $this->ab->attackFromA(fn () => Note::query()->delete());

        expect($this->ab->thrown)->toBeNull();
    });
});

describe('models loaded without the scope', function (): void {
    it('cannot be updated or deleted from another wedding', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, WeddingContextMismatch::class);
    })->with([
        'save' => function (TenantAB $ab): void {
            $victim = $ab->victims()[0];
            $victim->body = 'hacked';
            $victim->save();
        },
        'update' => fn (TenantAB $ab) => $ab->victims()[0]->update(['body' => 'hacked']),
        'delete' => fn (TenantAB $ab) => $ab->victims()[0]->delete(),
        'increment' => fn (TenantAB $ab) => $ab->victims()[0]->increment('views'),
        'hydrate then delete' => fn (TenantAB $ab) => Note::query()->hydrate([$ab->victims()[0]->getAttributes()])->first()?->delete(),
        'newFromBuilder then save' => function (TenantAB $ab): void {
            $note = (new Note)->newFromBuilder($ab->victims()[0]->getAttributes());
            $note->body = 'hacked';
            $note->save();
        },
    ]);

    it('cannot be soft deleted, restored or force deleted from another wedding', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, WeddingContextMismatch::class);
    })->with([
        'soft delete' => fn (TenantAB $ab) => (new SoftNote)->newFromBuilder($ab->victims()[0]->getAttributes())->delete(),
        'force delete' => fn (TenantAB $ab) => (new SoftNote)->newFromBuilder($ab->victims()[0]->getAttributes())->forceDelete(),
        'force delete, quietly' => fn (TenantAB $ab) => (new SoftNote)->newFromBuilder($ab->victims()[0]->getAttributes())->forceDeleteQuietly(),
    ]);

    it('cannot be touched without a context', function (Closure $operation): void {
        $victim = $this->ab->victims()[0];

        expect(fn () => $operation($victim))->toThrow(MissingWeddingContext::class);
    })->with([
        'save' => function (Note $note): void {
            $note->body = 'x';
            $note->save();
        },
        'delete' => fn (Note $note) => $note->delete(),
        'deleteQuietly' => fn (Note $note) => $note->deleteQuietly(),
    ]);

    it('can still be modified and deleted from its own wedding', function (): void {
        $this->ab->inB(function (): void {
            $note = Note::query()->firstOrFail();
            $note->body = 'edited';
            $note->save();
            $note->delete();
        });

        expect($this->ab->inB(fn () => Note::query()->count()))->toBe(0);
    });

    it('cannot be restored from another wedding', function (): void {
        $this->ab->inB(fn () => SoftNote::query()->findOrFail($this->noteB->getKey())->delete());
        $row = $this->ab->inB(fn () => SoftNote::query()->onlyTrashed()->firstOrFail());

        $this->ab->actAsA();

        expect(fn () => (new SoftNote)->newFromBuilder($row->getAttributes())->restore())->toThrow(WeddingContextMismatch::class);
    });
});

describe('legitimate paths stay open', function (): void {
    it('lets a model do its own work in its own wedding', function (): void {
        $this->ab->actAsA();

        $note = Note::query()->firstOrFail();
        $note->increment('views');
        $note->refresh();

        $soft = SoftNote::query()->firstOrFail();
        $soft->delete();
        $soft->restore();
        $soft->forceDelete();

        expect($note->views)->toBe(1)->and(SoftNote::query()->withTrashed()->count())->toBe(0);
    });

    it('restores a model of a job without a context, then refuses it in another wedding', function (): void {
        $restored = (new Note)->newQueryForRestoration([$this->noteB->getKey()])->firstOrFail();

        expect($restored->wedding_id)->toBe($this->ab->b->id);

        $this->ab->actAsA();

        expect(fn () => $restored->delete())->toThrow(WeddingContextMismatch::class);
    });
});

describe('joins', function (): void {
    beforeEach(function (): void {
        [$this->tagA, $this->tagB] = $this->ab->seed(fn (string $label) => Tag::create(['note_id' => (string) Str::uuid7(), 'name' => "tag {$label}"]));
    });

    it('refuses a join on another scoped table', function (Closure $attack): void {
        expectBlocked($this->ab, $attack, UnscopedWeddingQuery::class);
    })->with([
        'join' => fn () => Note::query()->join('tenancy_test_tags', 'tenancy_test_tags.note_id', '=', 'tenancy_test_notes.id')->get(),
        'leftJoin' => fn () => Note::query()->leftJoin('tenancy_test_tags', 'tenancy_test_tags.note_id', '=', 'tenancy_test_notes.id')->get(),
        'rightJoin' => fn () => Note::query()->rightJoin('tenancy_test_tags', 'tenancy_test_tags.note_id', '=', 'tenancy_test_notes.id')->get(),
        'join with an alias' => fn () => Note::query()->join('tenancy_test_tags as t', 't.note_id', '=', 'tenancy_test_notes.id')->get(),
        'join with a closure' => fn () => Note::query()->join('tenancy_test_tags', fn ($join) => $join->on('tenancy_test_tags.note_id', '=', 'tenancy_test_notes.id'))->get(),
        'joinSub' => fn () => Note::query()->joinSub(Tag::query(), 't', 't.note_id', '=', 'tenancy_test_notes.id')->get(),
        'crossJoin' => fn () => Note::query()->crossJoin('tenancy_test_tags')->get(),
        'join on the weddings table' => fn () => Note::query()->join('weddings', 'weddings.id', '=', 'tenancy_test_notes.id')->get(),
    ]);

    it('allows a join on a table without wedding_id, and a join that is bound to the wedding', function (): void {
        $this->ab->actAsA();

        $withLabels = Note::query()->join('tenancy_test_labels', 'tenancy_test_labels.id', '=', 'tenancy_test_notes.id')->count();
        $bound = Note::query()
            ->join('tenancy_test_tags', fn ($join) => $join
                ->on('tenancy_test_tags.note_id', '=', 'tenancy_test_notes.id')
                ->on('tenancy_test_tags.wedding_id', '=', 'tenancy_test_notes.wedding_id'))
            ->count();

        $weddings = Note::query()->join('weddings', 'weddings.id', '=', 'tenancy_test_notes.wedding_id')->pluck('weddings.slug')->all();

        expect($withLabels)->toBe(0)->and($bound)->toBe(0)->and($weddings)->toBe(['alpha']);
    });
});
