<?php

declare(strict_types=1);

use App\Support\Tenancy\WeddingContext;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\TenantAB;

/*
 * A8 (relecture sécurité tâche 16) : `TenantAB` voit une fuite cachée dans une réponse HTTP, un objet à propriétés privées,
 * un JsonSerializable, un Arrayable, un Stringable ; un agrégat se vérifie par `assertAggregateEquals`. Ce fichier est
 * aussi l'exemple HTTP à copier pour une PR security (route de mariage, attaque de A vers B).
 */

/** Message de l'échec d'assertion levé par le helper, ou « no failure » s'il n'a rien vu. */
function failureOf(Closure $run): string
{
    try {
        $run();
    } catch (Throwable $failure) {
        return $failure::class.': '.$failure->getMessage();
    }

    return 'no failure';
}

beforeEach(function (): void {
    $this->ab = TenantAB::fresh();
    [$this->noteA, $this->noteB] = $this->ab->seed(fn (string $label) => Note::create(['body' => $label]));
    $this->leak = $this->noteB->body;
});

it('sees a marker of B hidden in these return values', function (Closure $hide): void {
    expect(failureOf(fn () => $this->ab->attackFromA(fn () => $hide()($this->leak))))->toContain('leaked');
})->with([
    'a Response' => fn () => fn (string $leak) => new Response("<p>{$leak}</p>"),
    'a TestResponse' => fn () => fn (string $leak) => new TestResponse(new Response("<p>{$leak}</p>")),
    'a streamed response' => fn () => fn (string $leak) => new StreamedResponse(function () use ($leak): void {
        echo $leak;
    }),
    'an object with a private property' => fn () => fn (string $leak) => new class($leak)
    {
        public function __construct(private string $secret) {}
    },
    'a JsonSerializable' => fn () => fn (string $leak) => new class($leak) implements JsonSerializable
    {
        public function __construct(private string $secret) {}

        public function jsonSerialize(): array
        {
            return ['x' => $this->secret];
        }
    },
    'an Arrayable' => fn () => fn (string $leak) => new class($leak) implements Arrayable
    {
        public function __construct(private string $secret) {}

        public function toArray(): array
        {
            return ['x' => $this->secret];
        }
    },
    'a Stringable' => fn () => fn (string $leak) => new class($leak) implements Stringable
    {
        public function __construct(private string $secret) {}

        public function __toString(): string
        {
            return $this->secret;
        }
    },
    'a nested array of objects' => fn () => fn (string $leak) => ['a' => [new ArrayObject(['k' => $leak])]],
]);

it('accepts the same shapes when they only hold data of A', function (): void {
    $this->ab->attackFromA(fn () => [new Response('A'), new class
    {
        private string $x = 'A';
    }]);

    expect($this->ab->thrown)->toBeNull();
});

it('checks an aggregate against the value of A alone', function (): void {
    $this->ab->assertAggregateEquals(fn () => Note::query()->count(), 1);

    expect(failureOf(fn () => $this->ab->assertAggregateEquals(fn () => DB::table('tenancy_test_notes')->count(), 1)))
        ->toContain('another wedding');
});

describe('over HTTP (the example to copy for a security PR)', function (): void {
    beforeEach(function (): void {
        Route::middleware(['web', 'wedding.guest'])
            ->domain('{slug}.'.config('hosts.guest_domain'))
            ->where(['slug' => config('hosts.slug_pattern')])
            ->group(function (): void {
                // Les paramètres du domaine (`{slug}`) passent en premier à l'action.
                // Route sûre : la requête lit par le modèle scopé. `abort(404)` plutôt que `findOrFail` : le message de
                // `ModelNotFoundException` répète l'id demandé, que le helper prendrait pour une fuite (l'attaquant le connaît).
                Route::get('/_test/notes/{id}', fn (string $slug, string $id) => response()->json(Note::query()->whereKey($id)->first() ?? abort(404)))->name('test.notes.safe');
                // Route fautive : elle lit la table sans passer par le scope (ce que la PR security doit rendre impossible).
                Route::get('/_test/leaky/{id}', fn (string $slug, string $id) => response()->json(DB::table('tenancy_test_notes')->where('id', $id)->first()))->name('test.notes.leaky');
            });
    });

    it('stays in the wedding of the sub-domain, and answers 200 for its own rows', function (): void {
        $host = 'https://alpha.'.config('hosts.guest_domain');

        $this->ab->attackOverHttp(fn () => $this->getJson("{$host}/_test/notes/{$this->noteA->id}"));

        expect($this->ab->returned->getStatusCode())->toBe(200);
    });

    it('does not serve a row of B on the sub-domain of A', function (): void {
        $host = 'https://alpha.'.config('hosts.guest_domain');

        $this->ab->attackOverHttp(fn () => $this->getJson("{$host}/_test/notes/{$this->noteB->id}"));

        expect($this->ab->returned->getStatusCode())->toBe(404)
            ->and(app(WeddingContext::class)->has())->toBeFalse();
    });

    it('turns red when a route leaks the row of B', function (): void {
        $host = 'https://alpha.'.config('hosts.guest_domain');

        expect(failureOf(fn () => $this->ab->attackOverHttp(fn () => $this->getJson("{$host}/_test/leaky/{$this->noteB->id}"))))
            ->toContain('leaked');
    });
});
