<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Laravel\Octane\ApplicationFactory;
use Laravel\Octane\Testing\Fakes\FakeClient;
use Laravel\Octane\Testing\Fakes\FakeWorker;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Tenancy\CreateWeddingProbe;

/*
 * Tâche 70 : un processus qui reste en vie entre les requêtes peut garder un contrôleur sur sa route (`Route::$controller`)
 * alors que le conteneur recrée `WeddingContext` (`scoped`). Une classe qui a reçu le contexte par son constructeur lit
 * alors celui d'une requête précédente.
 *
 * Deux cycles sont rejoués, deux requêtes à la suite pour deux mariages différents, sur un contrôleur du site du mariage
 * (accueil réel) et sur `CreateWedding` (contrôleur de test taillé comme celui de la console) :
 * - Octane : `FakeWorker` d'Octane 2.27, qui passe par le vrai `ApplicationGateway` (clone de l'application, `scoped`
 *   vidés, `flushController()` après chaque requête) ;
 * - serveur des tests navigateur (`pest-plugin-browser` 5.3, `LaravelHttpServer`) : même application, `scoped` vidés,
 *   mais la route garde son contrôleur. C'est ce cycle qui faisait échouer `AdminWeddingFormTest` après `AdminLoginTest`.
 */

function reuseGuestUrl(string $slug): string
{
    return "https://{$slug}.".config('hosts.guest_domain').'/';
}

function reuseGuestRequest(string $slug): Request
{
    $request = Request::create(reuseGuestUrl($slug));
    // Version des assets telle que le middleware la calcule (hash du manifeste Vite s'il existe), sinon 409.
    $request->headers->add(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version($request)]);

    return $request;
}

function reuseCreateRequest(string $slug): Request
{
    return Request::create('https://'.config('hosts.admin').'/_test/create-wedding', 'POST', ['slug' => $slug]);
}

function reuseRegisterCreateProbe(Application $app): void
{
    $app->make('router')->middleware('web')->withoutMiddleware('web')
        ->domain(config('hosts.admin'))
        ->post('_test/create-wedding', CreateWeddingProbe::class);
}

/**
 * Cycle d'Octane : les requêtes passent par le vrai worker, une application clonée chacune.
 *
 * @param  list<Request>  $requests
 * @return list<Response>
 */
function reuseThroughOctaneWorker(array $requests): array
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
            $connection = $app->make('db')->connection();
            $connection->setPdo($this->pdo);
            // Le PDO partagé est déjà dans la transaction du test (RefreshDatabase) : le worker passe par des savepoints.
            (fn () => $this->transactions = 1)->call($connection);
            reuseRegisterCreateProbe($app);

            return $app;
        }
    };

    $client = new FakeClient($requests);

    try {
        $worker = new FakeWorker($factory, $client);
        $worker->boot();
        $worker->run();
    } finally {
        Container::setInstance($previous);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($previous);
    }

    expect($client->errors)->toBe([]);

    return $client->responses;
}

/**
 * Cycle du serveur des tests navigateur : même application et même routeur, `scoped` oubliés après chaque requête,
 * contrôleur gardé sur la route.
 *
 * @param  list<Request>  $requests
 * @return list<Response>
 */
function reuseThroughLongLivedServer(array $requests): array
{
    reuseRegisterCreateProbe(app());

    return array_map(function (Request $request): Response {
        $kernel = app(HttpKernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        app()->forgetScopedInstances();
        Facade::clearResolvedInstances();

        return $response;
    }, $requests);
}

function reuseFailureOf(Response $response): string
{
    $exception = property_exists($response, 'exception') ? $response->exception : null;

    return $exception instanceof Throwable ? $exception::class.': '.$exception->getMessage() : 'status '.$response->getStatusCode();
}

/** @param  list<Response>  $responses */
function reusePartnersOf(array $responses): array
{
    return array_map(function (Response $response): mixed {
        expect($response->getStatusCode())->toBe(200, reuseFailureOf($response));

        return json_decode((string) $response->getContent(), true)['props']['wedding']['partnerOne'];
    }, $responses);
}

/** @param  list<Response>  $responses */
function reuseCreationsOf(array $responses): array
{
    return array_map(function (Response $response): mixed {
        expect($response->getStatusCode())->toBe(200, reuseFailureOf($response));

        return json_decode((string) $response->getContent(), true);
    }, $responses);
}

beforeEach(function (): void {
    Wedding::factory()->published()->create(['slug' => 'alpha', 'partner_one' => 'Alice', 'partner_two' => 'Arnaud']);
    Wedding::factory()->published()->create(['slug' => 'bravo', 'partner_one' => 'Béa', 'partner_two' => 'Bruno']);
});

$cycles = [
    'Octane worker' => fn (array $requests): array => reuseThroughOctaneWorker($requests),
    'long-lived server that keeps controllers' => fn (array $requests): array => reuseThroughLongLivedServer($requests),
];

it('serves each guest site its own wedding, request after request', function (Closure $cycle): void {
    $responses = $cycle([reuseGuestRequest('alpha'), reuseGuestRequest('bravo'), reuseGuestRequest('alpha')]);

    expect(reusePartnersOf($responses))->toBe(['Alice', 'Béa', 'Alice']);
})->with($cycles);

it('creates each wedding with its own base events, request after request', function (Closure $cycle): void {
    $responses = $cycle([reuseCreateRequest('charlie'), reuseCreateRequest('delta')]);

    expect(reuseCreationsOf($responses))->toBe([
        ['slug' => 'charlie', 'events' => ['Cérémonie', 'Repas']],
        ['slug' => 'delta', 'events' => ['Cérémonie', 'Repas']],
    ]);
})->with($cycles);

it('keeps the controller on the route in the long-lived cycle, which is what this test relies on', function (): void {
    reuseThroughLongLivedServer([reuseCreateRequest('echo')]);

    $route = app('router')->getRoutes()->match(reuseCreateRequest('foxtrot'));
    $controller = (fn (): mixed => $this->controller)->call($route);

    expect($route)->toBeInstanceOf(RoutingRoute::class)
        ->and($controller)->toBeInstanceOf(CreateWeddingProbe::class);
});
