<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\MissingWeddingContext;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\Tenancy\CallbackJob;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\RecordingJob;

/*
 * Travail après la réponse (S6, relecture sécurité de la tâche 14, P2-1).
 *
 * `terminate` des middlewares de route (qui vide le contexte) passe avant `defer()`, `app()->terminating()` et
 * `dispatch()->afterResponse()` : ces callbacks voient un contexte vide. Sans capture, ils échouent avec
 * `MissingWeddingContext` ; Laravel rapporte alors l'exception (journal) au lieu de la perdre. Règle : capturer le
 * mariage avec `WeddingContext::carry()` avant la réponse, ou partir en job (`WeddingJob`).
 */

/** Les trois façons de planifier du travail après la réponse. */
function scheduleAfterResponse(string $how, Closure $work): void
{
    match ($how) {
        'defer' => defer($work),
        'terminating' => app()->terminating($work),
        'afterResponse' => dispatch(new CallbackJob($work))->afterResponse(),
    };
}

beforeEach(function (): void {
    $this->wedding = Wedding::factory()->create(['slug' => 'alpha']);
    Gate::define('access-wedding', fn (?object $user, Wedding $wedding): bool => true);
    $this->seen = [];

    Route::middleware(['web', 'wedding.context'])
        ->domain(config('hosts.app'))
        ->prefix('w/{wedding}')
        ->group(function (): void {
            Route::get('_test/after/{how}/{mode}', function (Wedding $wedding, string $how, string $mode) {
                $context = app(WeddingContext::class);
                $work = fn () => $this->seen[] = ['context' => $context->has(), 'notes' => Note::query()->count()];

                scheduleAfterResponse($how, $mode === 'carry' ? $context->carry($work) : $work);

                return response('ok');
            });
        });
});

/*
 * « Bruyamment » : `defer()` et `dispatch()->afterResponse()` rapportent l'exception au gestionnaire (journal) ;
 * `terminating()` la laisse remonter, et Octane la rapporte (`WorkerErrorOccurred`). Rien n'est avalé en silence.
 */
it('loses the context after the response, so uncaptured work fails loudly instead of silently', function (string $how): void {
    Exceptions::fake();
    $get = fn () => $this->get('https://'.config('hosts.app').'/w/alpha/_test/after/'.$how.'/bare');

    if ($how === 'terminating') {
        expect($get)->toThrow(MissingWeddingContext::class);
    } else {
        $get()->assertOk();
        Exceptions::assertReported(MissingWeddingContext::class);
    }

    expect($this->seen)->toBe([]);
})->with(['defer', 'terminating', 'afterResponse']);

it('runs captured work in the wedding of the request, then leaves no context behind', function (string $how): void {
    Exceptions::fake();
    app(WeddingContext::class)->run($this->wedding, fn () => Note::create(['body' => 'a']));

    $this->get('https://'.config('hosts.app').'/w/alpha/_test/after/'.$how.'/carry')->assertOk();

    Exceptions::assertNothingReported();
    expect($this->seen)->toBe([['context' => true, 'notes' => 1]])
        ->and(app(WeddingContext::class)->has())->toBeFalse();
})->with(['defer', 'terminating', 'afterResponse']);

it('refuses to capture without a wedding, at capture time and not later', function (): void {
    expect(fn () => app(WeddingContext::class)->carry(fn () => null))->toThrow(MissingWeddingContext::class);
});

it('passes arguments and the return value through, and restores the previous context', function (): void {
    $context = app(WeddingContext::class);
    $a = Wedding::factory()->create();
    $b = Wedding::factory()->create();

    $context->set($a);
    $carried = $context->carry(fn (int $x, int $y): array => [$x + $y, $context->id()]);

    $context->clear();
    $context->set($b);

    expect($carried(2, 3))->toBe([5, $a->id])
        ->and($context->id())->toBe($b->id);
});

/*
 * Un vrai `WeddingJob` (`ShouldQueue`) passe par la file `sync` en `dispatchSync` comme en `afterResponse()` : le
 * middleware `RestoreWeddingContext` s'applique, `carry()` n'est pas nécessaire. (Un objet qui n'est pas `ShouldQueue`,
 * comme `CallbackJob`, n'a pas de middleware : voir plus haut.)
 */
it('runs a wedding job dispatched synchronously in its own wedding, then restores the caller context', function (): void {
    $context = app(WeddingContext::class);
    $other = Wedding::factory()->create(['slug' => 'bravo']);
    $output = tempnam(sys_get_temp_dir(), 'wedding-sync-');
    $job = $context->run($this->wedding, fn () => new RecordingJob('sync', $output));

    $context->run($other, function () use ($job, $context, $other): void {
        dispatch_sync($job);

        expect($context->id())->toBe($other->id);
    });

    expect(file_get_contents($output))->toContain('"wedding":"alpha"');
    unlink($output);
});

it('runs a wedding job dispatched after the response in the wedding of the request', function (): void {
    Exceptions::fake();
    $output = tempnam(sys_get_temp_dir(), 'wedding-after-');

    Route::middleware(['web', 'wedding.context'])
        ->domain(config('hosts.app'))
        ->prefix('w/{wedding}')
        ->get('_test/after-job', function (Wedding $wedding) use ($output) {
            dispatch(new RecordingJob('after', $output))->afterResponse();

            return response('ok');
        });

    $this->get('https://'.config('hosts.app').'/w/alpha/_test/after-job')->assertOk();

    Exceptions::assertNothingReported();
    expect(file_get_contents($output))->toContain('"wedding":"alpha"')
        ->and(app(WeddingContext::class)->has())->toBeFalse();
    unlink($output);
});
