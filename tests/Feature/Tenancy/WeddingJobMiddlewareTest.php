<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\JobWithoutWedding;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\RestoreWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Tests\Support\Tenancy\InheritedNoteJob;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\NoteJob;
use Tests\Support\Tenancy\RecordingJob;

/*
 * Middleware de job (S6) : `RestoreWeddingContext` pose le mariage du job, puis rétablit l'état d'avant, y compris
 * si le job échoue ; un job sans `wedding_id` (ou d'un mariage supprimé) échoue. Le même scénario sur un vrai
 * `queue:work` (file `database`) : WeddingJobQueueWorkerTest.
 */

beforeEach(function (): void {
    $this->a = Wedding::factory()->create(['slug' => 'alpha']);
    $this->b = Wedding::factory()->create(['slug' => 'bravo']);
    $this->context = app(WeddingContext::class);
    $this->middleware = new RestoreWeddingContext;
    $this->output = tempnam(sys_get_temp_dir(), 'wedding-job-');
});

afterEach(function (): void {
    @unlink($this->output);
});

/** Un job de `$wedding`, créé là où le contexte existe, comme à l'expédition. */
function jobFor(Wedding $wedding, string $label = 'job', bool $fails = false): RecordingJob
{
    return app(WeddingContext::class)->run($wedding, fn (): RecordingJob => new RecordingJob($label, '/dev/null', $fails));
}

it('captures the current wedding when the job is created, and refuses to be created without one', function (): void {
    expect(jobFor($this->a)->weddingId())->toBe($this->a->id)
        ->and(fn () => new RecordingJob('x', '/dev/null'))->toThrow(MissingWeddingContext::class);
});

it('sets the wedding of the job while it runs, then clears it', function (): void {
    $seen = $this->middleware->handle(jobFor($this->a), fn () => $this->context->wedding()->slug);

    expect($seen)->toBe('alpha')
        ->and($this->context->has())->toBeFalse();
});

it('clears the context when the job fails', function (): void {
    $run = fn () => $this->middleware->handle(jobFor($this->a), function (): never {
        expect($this->context->id())->toBe($this->a->id);

        throw new RuntimeException('boom');
    });

    expect($run)->toThrow(RuntimeException::class, 'boom')
        ->and($this->context->has())->toBeFalse();
});

it('does not let a job inherit the context of the previous job on the same worker', function (): void {
    $this->middleware->handle(jobFor($this->a), fn () => null);

    // Le job suivant, d'un autre mariage : il voit le sien, jamais celui d'avant.
    $seen = $this->middleware->handle(jobFor($this->b), fn () => $this->context->wedding()->slug);

    expect($seen)->toBe('bravo');

    // Un job suivant sans mariage échoue au lieu de réutiliser « bravo ».
    expect(fn () => $this->middleware->handle(jobFor($this->b)->withoutWedding(), fn () => 'ran'))
        ->toThrow(JobWithoutWedding::class);
});

it('fails a job without a wedding_id, and never runs it', function (): void {
    $ran = false;

    expect(fn () => $this->middleware->handle(jobFor($this->a)->withoutWedding(), function () use (&$ran): void {
        $ran = true;
    }))->toThrow(JobWithoutWedding::class)
        ->and($ran)->toBeFalse()
        ->and($this->context->has())->toBeFalse();
});

it('fails a job whose wedding no longer exists', function (): void {
    $job = jobFor($this->a);
    // Un mariage ne se supprime que depuis son propre contexte.
    $this->context->run($this->a, fn () => $this->a->delete());

    expect(fn () => $this->middleware->handle($job, fn () => 'ran'))->toThrow(JobWithoutWedding::class);
});

it('fails a job that is not a wedding job', function (): void {
    expect(fn () => $this->middleware->handle(new stdClass, fn () => 'ran'))->toThrow(JobWithoutWedding::class);
});

it('restores the context of the caller, as the sync queue needs', function (): void {
    $this->context->set($this->b);

    $this->middleware->handle(jobFor($this->a), fn () => expect($this->context->id())->toBe($this->a->id));

    expect($this->context->id())->toBe($this->b->id);
});

it('makes every wedding job run through the middleware', function (): void {
    expect(jobFor($this->a)->middleware())->toEqual([new RestoreWeddingContext]);
});

describe('models carried by a job', function (): void {
    beforeEach(function (): void {
        $this->noteA = $this->context->run($this->a, fn () => Note::create(['body' => 'secret A']));
        $this->noteB = $this->context->run($this->b, fn () => Note::create(['body' => 'secret B']));
    });

    it('runs a job whose models belong to its wedding', function (): void {
        $job = $this->context->run($this->a, fn () => new NoteJob($this->noteA))->throughPayload();

        expect($this->middleware->handle($job, fn () => $job->handle()))->toBe('secret A');
    });

    it('fails, without reading or deleting, a job redirected to another wedding that carries a note of A (probe A1)', function (): void {
        // Le payload est altéré : le `wedding_id` vise B, la note est celle de A.
        $job = $this->context->run($this->a, fn () => new NoteJob($this->noteA))->withWeddingId($this->b->id)->throughPayload();
        $ran = false;

        expect(fn () => $this->middleware->handle($job, function () use ($job, &$ran): void {
            $ran = true;
            $job->handle();
        }))->toThrow(JobWithoutWedding::class, 'not the wedding of the job')
            ->and($ran)->toBeFalse()
            ->and($this->context->has())->toBeFalse()
            ->and($this->context->run($this->a, fn () => Note::query()->count()))->toBe(1);
    });

    it('also checks models held in arrays and collections', function (): void {
        $job = $this->context->run($this->a, fn () => new NoteJob($this->noteA));
        $job->others = [$this->noteB];

        expect(fn () => $this->middleware->handle($job->throughPayload(), fn () => 'ran'))->toThrow(JobWithoutWedding::class);
    });

    it('fails, instead of stopping silently, on a model nested deeper than the walk goes (probe A1-bis 1)', function (): void {
        $deep = $this->noteB;

        foreach (range(1, 12) as $ignored) {
            $deep = [$deep];
        }

        $job = $this->context->run($this->a, fn () => new NoteJob($this->noteA));
        $job->others = $deep;

        expect(fn () => $this->middleware->handle($job, fn () => 'ran'))->toThrow(JobWithoutWedding::class, 'too deeply');
    });

    it('fails on a model of another wedding held by a chain of objects', function (): void {
        $holder = (object) ['inner' => (object) ['inner' => (object) ['inner' => (object) ['inner' => (object) ['inner' => (object) ['notes' => collect([$this->noteB])]]]]]];
        $job = $this->context->run($this->a, fn () => new NoteJob($this->noteA));
        $job->others = [$holder];

        expect(fn () => $this->middleware->handle($job, fn () => 'ran'))->toThrow(JobWithoutWedding::class);
    });

    it('checks the private properties of parent classes (probe A1-bis 2)', function (): void {
        $own = $this->context->run($this->a, fn () => new InheritedNoteJob($this->noteA));
        $foreign = $this->context->run($this->a, fn () => new InheritedNoteJob($this->noteB));

        expect($this->middleware->handle($own, fn () => $own->readHidden()))->toBe('secret A')
            ->and(fn () => $this->middleware->handle($foreign, fn () => $foreign->readHidden()))->toThrow(JobWithoutWedding::class);
    });

    it('checks the loaded relations of a model, also inside an array or a collection (probe A1-bis 3)', function (): void {
        $this->noteA->setRelation('linked', $this->noteB);
        $job = $this->context->run($this->a, fn () => new NoteJob($this->noteA));

        expect(fn () => $this->middleware->handle($job, fn () => 'ran'))->toThrow(JobWithoutWedding::class);

        $other = $this->context->run($this->a, fn () => new NoteJob($this->context->run($this->a, fn () => Note::create(['body' => 'plain']))));
        $other->others = [$this->noteA];

        expect(fn () => $this->middleware->handle($other, fn () => 'ran'))->toThrow(JobWithoutWedding::class);

        $viaCollection = $this->context->run($this->a, fn () => new NoteJob($this->noteA->setRelation('linked', $this->noteA)));
        $viaCollection->others = [collect([$this->noteA->setRelation('linked', collect([$this->noteB]))])->all()];

        expect(fn () => $this->middleware->handle($viaCollection, fn () => 'ran'))->toThrow(JobWithoutWedding::class);
    });

    it('cannot have its wedding rewritten from the outside', function (): void {
        $job = jobFor($this->a);

        expect(fn () => $job->weddingId = $this->b->id)->toThrow(Error::class)
            ->and($job->weddingId())->toBe($this->a->id);
    });
});

it('fails a job whose wedding_id is not a UUID, without hitting the database', function (): void {
    expect(fn () => $this->middleware->handle(jobFor($this->a)->withWeddingId('not-a-uuid'), fn () => 'ran'))
        ->toThrow(JobWithoutWedding::class, 'not a UUID');
});

it('runs failed() handlers in the wedding of the job', function (): void {
    $job = jobFor($this->a);
    $seen = (fn () => $this->inWeddingContext(fn () => app(WeddingContext::class)->wedding()->slug))->call($job);

    expect($seen)->toBe('alpha')->and($this->context->has())->toBeFalse();
});
