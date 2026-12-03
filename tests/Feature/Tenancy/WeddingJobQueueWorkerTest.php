<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\JobWithoutWedding;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\NoteTable;
use Tests\Support\Tenancy\RecordingJob;

/*
 * Jobs de mariage sur la vraie file `database`, traités par un vrai `php artisan queue:work` (processus séparé,
 * comme le conteneur `worker`). Le test et le worker partagent une base SQLite **fichier** jetable (la base en
 * mémoire des autres tests n'est pas visible d'un autre processus).
 */

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/wedding-queue-'.bin2hex(random_bytes(6));
    mkdir($this->dir);
    $this->database = $this->dir.'/queue.sqlite';
    $this->output = $this->dir.'/out.jsonl';
    touch($this->database);

    $this->previousDefault = config('database.default');
    config(['database.connections.queue_file' => [
        ...config('database.connections.sqlite'),
        'database' => $this->database,
        'url' => null,
    ]]);
    config(['database.default' => 'queue_file']);
    DB::setDefaultConnection('queue_file');

    Artisan::call('migrate', ['--force' => true]);
    NoteTable::create();

    $this->a = Wedding::factory()->create(['slug' => 'alpha']);
    $this->b = Wedding::factory()->create(['slug' => 'bravo']);
});

afterEach(function (): void {
    DB::purge('queue_file');
    config(['database.default' => $this->previousDefault]);
    DB::setDefaultConnection($this->previousDefault);

    foreach (glob($this->dir.'/*') ?: [] as $file) {
        unlink($file);
    }

    rmdir($this->dir);
});

/** Expédie un job comme le ferait le code applicatif : dans le contexte du mariage, sur la file `database`. */
function queueJob(Wedding $wedding, string $label, bool $fails = false, bool $withoutWedding = false): void
{
    app(WeddingContext::class)->run($wedding, function () use ($label, $fails, $withoutWedding): void {
        $job = new RecordingJob($label, test()->output, $fails);

        if ($withoutWedding) {
            $job->withoutWedding();
        }

        dispatch($job->onConnection('database'));
    });
}

/** Un vrai `queue:work` ; retourne la sortie. */
function runQueueWorker(string ...$options): string
{
    $process = new Process([PHP_BINARY, 'artisan', 'queue:work', 'database', ...$options, '--tries=3', '--sleep=0', '--no-interaction'], base_path(), [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => test()->database,
        'DB_URL' => '',
        'QUEUE_CONNECTION' => 'database',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
    ]);
    $process->setTimeout(60)->run();

    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());

    return $process->getOutput();
}

/** @return list<array{label: string, pid: int, wedding: ?string, notes_seen: ?int}> */
function recordedRuns(): array
{
    $lines = is_file(test()->output) ? file(test()->output, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

    return array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), $lines ?: []);
}

/** @return list<string> `label@mariage:notes vues`, dans l'ordre d'exécution */
function summaries(): array
{
    return array_map(fn (array $r): string => "{$r['label']}@{$r['wedding']}:{$r['notes_seen']}", recordedRuns());
}

it('runs a job in its wedding with queue:work --once, and leaves the test process untouched', function (): void {
    queueJob($this->a, 'one');

    runQueueWorker('--once');

    expect(summaries())->toBe(['one@alpha:0'])
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(app(WeddingContext::class)->has())->toBeFalse();

    // Le job a écrit dans le mariage d'origine, pas dans l'autre.
    $notes = fn (Wedding $w) => app(WeddingContext::class)->run($w, fn () => Note::query()->pluck('body')->all());
    expect($notes($this->a))->toBe(['one'])->and($notes($this->b))->toBe([]);
});

it('keeps consecutive jobs of one worker apart, even after a failure', function (): void {
    queueJob($this->a, 'a1');
    queueJob($this->b, 'b1', fails: true);
    queueJob($this->a, 'a2');
    queueJob($this->b, 'b2');

    // `--tries=3` : b1 est retenté deux fois (sur le même worker) avant d'échouer pour de bon.
    runQueueWorker('--stop-when-empty');

    // `label@mariage:notes vues`. Chaque job ne voit que les notes de son mariage (a2 voit a1 ; b2 voit b1, créée
    // avant l'échec) : rien ne vient du job d'avant ni de l'autre mariage.
    expect(array_unique(array_column(recordedRuns(), 'pid')))->toHaveCount(1)
        ->and(summaries())->toBe(['a1@alpha:0', 'b1@bravo:0', 'a2@alpha:1', 'b2@bravo:1', 'b1@bravo:2', 'b1@bravo:3'])
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('fails a job without a wedding_id on a real worker, without retrying it, and the next job is unaffected', function (): void {
    queueJob($this->a, 'orphan', withoutWedding: true);
    queueJob($this->b, 'next');

    runQueueWorker('--stop-when-empty');

    $failed = DB::table('failed_jobs')->get();

    expect(summaries())->toBe(['next@bravo:0'])
        ->and($failed)->toHaveCount(1)
        ->and($failed[0]->exception)->toContain(JobWithoutWedding::class)
        ->and(DB::table('jobs')->count())->toBe(0);
});
