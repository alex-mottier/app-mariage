<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Support\Tenancy\WeddingContext;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\Octane\OctaneServer;
use Tests\Support\Tenancy\Note;
use Tests\Support\Tenancy\NoteTable;

/*
 * Le VRAI worker (S6, tâche 15) : `octane:start --server=frankenphp --workers=1`, binaire FrankenPHP, sur un port libre
 * de 127.0.0.1 (jamais le 8443 de la pile Docker). Un seul worker sert toutes les requêtes ci-dessous à la suite ;
 * on prouve qu'elles ne partagent rien : ni le contexte du mariage, ni les données.
 *
 * `WorkerModeTest` (FakeWorker) reste le test rapide, sans binaire ; celui-ci rejoue le cycle sur le serveur réel.
 * Sauté sans binaire `frankenphp` ; échoue si `FRANKENPHP_REQUIRED=true` (CI : binaire épinglé, job `tests`).
 * Ce que ce test attrape et que FakeWorker ne voit pas : un contexte résolu au démarrage du worker et partagé par les
 * requêtes (singleton, `scoped` retiré, clear() oublié), vérifié en les cassant à la main. Comment il démarre le serveur :
 * tests/Support/Octane/OctaneServer.php.
 *
 * Mariages : `demo` (accès accordé par TestApplicationFactory) et `autre` (existe, accès refusé), avec 2 notes chacun.
 */

/** Sert tous les tests du fichier : démarré à la première utilisation, arrêté en fin de fichier. */
function octane(): OctaneServer
{
    static $server = null;

    if ($server instanceof OctaneServer) {
        return $server;
    }

    $server = OctaneServer::prepare();
    register_shutdown_function(fn () => $server->stop());

    // Base SQLite fichier partagée avec le serveur : créée et remplie ici, avec le contexte (BelongsToWedding).
    $previous = config('database.default');
    config(['database.connections.octane_file' => [...config('database.connections.sqlite'), 'database' => $server->databasePath(), 'url' => null]]);
    config(['database.default' => 'octane_file']);
    DB::setDefaultConnection('octane_file');
    touch($server->databasePath());

    try {
        Artisan::call('migrate', ['--force' => true]);
        NoteTable::create();

        $context = app(WeddingContext::class);

        foreach (['demo', 'autre'] as $slug) {
            $context->run(Wedding::factory()->published()->create(['slug' => $slug, 'partner_one' => "one-{$slug}", 'partner_two' => "two-{$slug}"]), function () use ($slug): void {
                Note::create(['body' => "{$slug}-1"]);
                Note::create(['body' => "{$slug}-2"]);
            });
        }
    } finally {
        DB::purge('octane_file');
        config(['database.default' => $previous]);
        DB::setDefaultConnection($previous);
    }

    try {
        $server->start();
    } catch (Throwable $e) {
        $server->stop();
        $server = null;

        throw $e;
    }

    return $server;
}

/** Une requête sur le worker, avec l'en-tête Host voulu (le serveur écoute `:port` : tout Host est accepté). */
function onWorker(string $host, string $path): ResponseInterface
{
    return (new Client(['http_errors' => false, 'allow_redirects' => false, 'timeout' => 20]))
        ->get('http://127.0.0.1:'.octane()->port.$path, ['headers' => ['Host' => $host]]);
}

/** @return array<string, mixed> */
function workerJson(ResponseInterface $response): array
{
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
}

function octaneGuestHost(string $slug): string
{
    return $slug.'.'.config('hosts.guest_domain');
}

it('serves two guest sites one after the other on the same worker without sharing anything', function (): void {
    $first = onWorker(octaneGuestHost('demo'), '/_test/which');
    $second = onWorker(octaneGuestHost('autre'), '/_test/which');
    $third = onWorker(octaneGuestHost('demo'), '/_test/which');

    expect([$first->getStatusCode(), $second->getStatusCode(), $third->getStatusCode()])->toBe([200, 200, 200]);

    [$a, $b, $c] = [workerJson($first), workerJson($second), workerJson($third)];

    // Même worker : même pid, numéros de série qui se suivent (le compteur vit dans le processus).
    expect($b['pid'])->toBe($a['pid'])->and($c['pid'])->toBe($a['pid'])
        ->and($b['serial'])->toBe($a['serial'] + 1)->and($c['serial'])->toBe($a['serial'] + 2);

    // Chacun voit son mariage et seulement ses données.
    expect([$a['context'], $a['host_slug'], $a['notes']])->toBe(['demo', 'demo', ['demo-1', 'demo-2']])
        ->and([$b['context'], $b['host_slug'], $b['notes']])->toBe(['autre', 'autre', ['autre-1', 'autre-2']])
        ->and([$c['context'], $c['notes']])->toBe(['demo', ['demo-1', 'demo-2']]);
});

it('leaves no wedding context behind for a request that sets none', function (): void {
    onWorker(octaneGuestHost('autre'), '/_test/which');
    $after = workerJson(onWorker(config('hosts.app'), '/_test/state'));

    expect($after['has_context'])->toBeFalse()
        ->and($after['context'])->toBeNull()
        ->and($after['notes'])->toBeNull();
});

it('answers 404 for an unknown guest site, then serves the next one normally', function (): void {
    $before = workerJson(onWorker(octaneGuestHost('demo'), '/_test/which'));
    $unknown = onWorker(octaneGuestHost('inconnu'), '/_test/which');
    $after = workerJson(onWorker(octaneGuestHost('autre'), '/_test/which'));
    $state = workerJson(onWorker(config('hosts.app'), '/_test/state'));

    expect($unknown->getStatusCode())->toBe(404)
        ->and($after['pid'])->toBe($before['pid'])
        ->and($after['context'])->toBe('autre')
        ->and($state['has_context'])->toBeFalse();
});

it('serves the real guest home of each wedding from the same worker', function (): void {
    // Page Inertia : le premier prénom du mariage est dans la prop `wedding` du JSON de la page (`<script data-page>`).
    $slugOf = function (string $slug): ?string {
        $html = (string) onWorker(octaneGuestHost($slug), '/')->getBody();

        return preg_match('/"wedding":\{"partnerOne":"([^"]+)"/', $html, $match) === 1 ? $match[1] : null;
    };

    expect($slugOf('demo'))->toBe('one-demo')
        ->and($slugOf('autre'))->toBe('one-autre')
        ->and($slugOf('demo'))->toBe('one-demo');
});

describe('back-office /w/{wedding}', function (): void {
    it('lets an authorized user in, with the wedding bound and in the context', function (): void {
        $response = onWorker(config('hosts.app'), '/w/demo/_test/which');
        $body = workerJson($response);

        expect($response->getStatusCode())->toBe(200)
            ->and([$body['bound'], $body['context'], $body['notes']])->toBe(['demo', 'demo', ['demo-1', 'demo-2']]);
    });

    it('refuses with 404 a wedding that exists but is not allowed, and an unknown one, identically', function (): void {
        $denied = onWorker(config('hosts.app'), '/w/autre/_test/which');
        $unknown = onWorker(config('hosts.app'), '/w/inexistant/_test/which');

        expect($denied->getStatusCode())->toBe(404)
            ->and($unknown->getStatusCode())->toBe(404)
            ->and((string) $denied->getBody())->toBe((string) $unknown->getBody());
    });

    it('does not let a refusal, or a success, leak into the next request', function (): void {
        $ok = workerJson(onWorker(config('hosts.app'), '/w/demo/_test/which'));
        onWorker(config('hosts.app'), '/w/autre/_test/which');
        $state = workerJson(onWorker(config('hosts.app'), '/_test/state'));
        $again = workerJson(onWorker(config('hosts.app'), '/w/demo/_test/which'));

        expect($state['has_context'])->toBeFalse()
            ->and($state['serial'])->toBe($ok['serial'] + 1)
            ->and($again['pid'])->toBe($ok['pid'])
            ->and($again['context'])->toBe('demo');
    });

    it('keeps the context for the whole of a streamed response, then clears it', function (): void {
        $client = new Client(['http_errors' => false, 'timeout' => 20, 'stream' => true]);
        $started = microtime(true);
        $response = $client->get('http://127.0.0.1:'.octane()->port.'/w/demo/_test/stream', ['headers' => ['Host' => config('hosts.app')]]);

        $body = $response->getBody();
        $firstChunkAt = null;
        $content = '';

        while (! $body->eof()) {
            $chunk = $body->read(8192);

            if ($chunk !== '' && $firstChunkAt === null) {
                $firstChunkAt = microtime(true) - $started;
            }

            $content .= $chunk;
        }

        $total = microtime(true) - $started;
        $parts = array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), array_filter(explode("\n", $content)));

        expect($response->getStatusCode())->toBe(200)
            ->and($response->hasHeader('Content-Length'))->toBeFalse()
            ->and(array_column($parts, 'part'))->toBe(['one', 'two', 'three'])
            // Le mariage est resté posé pendant tout l'envoi, et les données lues sont les siennes.
            ->and(array_unique(array_column($parts, 'context')))->toBe(['demo'])
            ->and(array_unique(array_column($parts, 'notes')))->toBe([2])
            // Vraiment envoyée par morceaux : le premier arrive bien avant la fin.
            ->and($firstChunkAt)->toBeLessThan($total - 0.15);

        $state = workerJson(onWorker(config('hosts.app'), '/_test/state'));
        expect($state['has_context'])->toBeFalse();
    });
});
