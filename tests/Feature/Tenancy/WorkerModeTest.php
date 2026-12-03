<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Testing\Fakes\FakeClient;
use Laravel\Octane\Testing\Fakes\FakeWorker;
use Symfony\Component\HttpFoundation\Response;

/*
 * Mode worker (Octane) : l'application de base est créée une fois, puis clonée en « bac à sable » à chaque requête.
 * Une closure qui capture l'application de base (`$this->app` dans un provider) lit alors un contexte que la requête
 * n'a jamais posé : les routes `/w/{wedding}` répondaient 500 en production alors que les tests classiques passaient.
 * `FakeWorker` rejoue ce cycle dans le processus de test. Le même cycle sur le vrai serveur FrankenPHP : OctaneWorkerTest.
 *
 * L'application du worker partage la connexion SQLite en mémoire du test (même PDO) pour voir ses données.
 */

/**
 * @param  list<string>  $paths
 * @return list<Response>
 */
function runThroughWorker(array $paths): array
{
    $pdo = DB::connection()->getPdo();
    $previous = Container::getInstance();

    $factory = new class(base_path(), $pdo) extends ApplicationFactory
    {
        public function __construct(string $basePath, private readonly PDO $pdo)
        {
            parent::__construct($basePath);
        }

        public function createApplication(array $initialInstances = []): Application
        {
            $app = parent::createApplication($initialInstances);

            $app->make('db')->connection()->setPdo($this->pdo);

            // Accès accordé à tous : seul le chemin de liaison du mariage est en jeu ici.
            $app->make(GateContract::class)->define('access-wedding', fn (?User $user, Wedding $wedding): bool => true);

            $app->make('router')->middleware(['web', 'wedding.context'])
                ->domain(config('hosts.app'))
                ->prefix('w/{wedding}')
                ->group(function (): void {
                    Route::get('_test/which', fn (Wedding $wedding) => response()->json([
                        'bound' => $wedding->slug,
                        'context' => app(WeddingContext::class)->wedding()->slug,
                    ]));
                });

            return $app;
        }
    };

    $client = new FakeClient(array_map(
        fn (string $path): Request => Request::create('https://'.config('hosts.app').$path),
        $paths,
    ));

    try {
        $worker = new FakeWorker($factory, $client);
        $worker->boot();
        $worker->run();
    } finally {
        // Octane remplace l'application « courante » : on rend la main à celle du test.
        Container::setInstance($previous);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($previous);
    }

    expect($client->errors)->toBe([]);

    return $client->responses;
}

it('binds the wedding on /w/{wedding} when the application is cloned per request', function (): void {
    Wedding::factory()->create(['slug' => 'alpha']);
    Wedding::factory()->create(['slug' => 'bravo']);

    $responses = runThroughWorker(['/w/alpha/_test/which', '/w/bravo/_test/which', '/w/alpha/_test/which']);

    expect(array_map(fn ($r): int => $r->getStatusCode(), $responses))->toBe([200, 200, 200])
        ->and(array_map(fn ($r): mixed => json_decode((string) $r->getContent(), true), $responses))->toBe([
            ['bound' => 'alpha', 'context' => 'alpha'],
            ['bound' => 'bravo', 'context' => 'bravo'],
            ['bound' => 'alpha', 'context' => 'alpha'],
        ]);
});
