<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Octane\OctaneServer;
use Tests\Support\Ssr\GuestSsrServer;

/*
 * Tâche 17 (ADR 005), « en local dans les conditions de prod » : le site invité est rendu côté serveur par SON bundle
 * SSR (serveur Node réel, compilé pour le test), avec les événements du foyer fournis par le DataProvider.
 * Contenu visible JS désactivé : on lit le HTML tel que le serveur le renvoie, sans exécuter aucun script.
 * Même chose sur le vrai worker FrankenPHP (sauté sans binaire ; CI : FRANKENPHP_REQUIRED=true).
 */

/** Un seul serveur SSR pour tout le fichier : construit et lancé à la première utilisation, arrêté en fin de processus. */
function guestSsr(): GuestSsrServer
{
    static $server = null;

    if ($server instanceof GuestSsrServer) {
        return $server;
    }

    $server = GuestSsrServer::build();
    register_shutdown_function(fn () => $server->stop());
    $server->start();

    return $server;
}

/** Le HTML sans aucun script : ce que voit un navigateur dont le JavaScript est désactivé. */
function withoutScripts(string $html): string
{
    return (string) preg_replace('#<script\b.*?</script>#s', '', $html);
}

function pageUrl(string $slug, ?string $foyer): string
{
    return "https://{$slug}.".config('hosts.guest_domain').'/demo/programme'.($foyer === null ? '' : "?foyer={$foyer}");
}

beforeEach(function (): void {
    $ssr = guestSsr();
    config([
        'inertia.ssr.enabled' => true,
        'inertia.ssr.ensure_bundle_exists' => true,
        'inertia.ssr.guest_url' => $ssr->url(),
        'inertia.ssr.guest_bundle' => $ssr->bundle(),
        // Le serveur du back-office n'existe pas dans ce test : toute requête vers lui échouerait.
        'inertia.ssr.url' => 'http://127.0.0.1:1',
    ]);
    Wedding::factory()->create(['slug' => 'demo']);
    Wedding::factory()->create(['slug' => 'autre']);
});

it('renders the household events on the server, readable with JavaScript disabled', function (): void {
    $html = $this->get(pageUrl('demo', 'foyer-b'))->assertOk()->getContent();
    $visible = withoutScripts($html);

    expect($visible)->toContain('data-event="vin-d-honneur"')
        ->toContain('data-event="diner"')
        ->toContain('Vin d’honneur')
        ->toContain('Domaine des Vignes')
        // Le foyer B n'est pas invité à la cérémonie ni au brunch.
        ->not->toContain('Cérémonie civile')
        ->not->toContain('Brunch du lendemain')
        // Rendu côté serveur : le corps de la page n'est pas la coquille vide `<div id="app"></div>`.
        ->not->toContain('<div id="app"></div>');
});

it('keeps an excluded block out of the server-rendered HTML as well as the page data', function (): void {
    $html = $this->get(pageUrl('demo', 'foyer-b'))->assertOk()->getContent();

    expect(withoutScripts($html))->not->toContain('Réservé à la famille')
        ->and($html)->not->toContain('Réservé à la famille')
        ->and($html)->not->toContain('programme-famille');

    expect(withoutScripts($this->get(pageUrl('demo', 'foyer-a'))->getContent()))->toContain('Réservé à la famille');
});

it('renders an anonymous visitor with the empty state, still on the server', function (): void {
    $visible = withoutScripts($this->get(pageUrl('demo', null))->assertOk()->getContent());

    expect($visible)->toContain('Aucun événement ne vous est encore attribué.')->not->toContain('data-event=');
});

it('never renders another wedding household or its events', function (): void {
    $visible = withoutScripts($this->get(pageUrl('demo', 'foyer-x'))->assertOk()->getContent());

    expect($visible)->not->toContain('Évènement secret des autres')->not->toContain('Lieu des autres');
});

it('falls back to the client-rendered page, with the data, when the SSR server is down', function (): void {
    config(['inertia.ssr.guest_url' => 'http://127.0.0.1:1']);

    $response = $this->get(pageUrl('demo', 'foyer-b'))->assertOk();

    expect(withoutScripts($response->getContent()))->not->toContain('data-event=')
        ->and($response->getContent())->toContain('data-page');
});

/** Le même rendu, de bout en bout, sur le vrai worker FrankenPHP : HTTP réel, SSR réel, mariages `demo` et `autre`. */
function workerWithSsr(): OctaneServer
{
    static $server = null;

    if ($server instanceof OctaneServer) {
        return $server;
    }

    $server = OctaneServer::prepare();
    register_shutdown_function(fn () => $server->stop());

    $previous = config('database.default');
    config(['database.connections.octane_file' => [...config('database.connections.sqlite'), 'database' => $server->databasePath(), 'url' => null]]);
    config(['database.default' => 'octane_file']);
    DB::setDefaultConnection('octane_file');
    touch($server->databasePath());

    try {
        Artisan::call('migrate', ['--force' => true]);
        Wedding::factory()->create(['slug' => 'demo']);
        Wedding::factory()->create(['slug' => 'autre']);
    } finally {
        DB::purge('octane_file');
        config(['database.default' => $previous]);
        DB::setDefaultConnection($previous);
    }

    $ssr = guestSsr();
    $server->withEnvironment([
        'INERTIA_SSR_ENABLED' => 'true',
        'INERTIA_SSR_GUEST_URL' => $ssr->url(),
        'INERTIA_SSR_GUEST_BUNDLE' => $ssr->bundle(),
        'INERTIA_SSR_URL' => 'http://127.0.0.1:1',
    ]);

    try {
        $server->start();
    } catch (Throwable $e) {
        $server->stop();
        $server = null;

        throw $e;
    }

    return $server;
}

function workerPage(string $slug, ?string $foyer): string
{
    $response = (new Client(['http_errors' => false, 'allow_redirects' => false, 'timeout' => 30]))->get(
        'http://127.0.0.1:'.workerWithSsr()->port.'/demo/programme'.($foyer === null ? '' : "?foyer={$foyer}"),
        ['headers' => ['Host' => $slug.'.'.config('hosts.guest_domain')]],
    );

    expect($response->getStatusCode())->toBe(200);

    return (string) $response->getBody();
}

it('renders the guest site on the real worker, SSR included, two weddings in a row without mixing them', function (): void {
    $first = withoutScripts(workerPage('demo', 'foyer-b'));
    $second = withoutScripts(workerPage('autre', 'foyer-x'));
    $third = withoutScripts(workerPage('demo', 'foyer-a'));

    expect($first)->toContain('data-event="diner"')->not->toContain('Évènement secret')->not->toContain('Brunch du lendemain')
        ->and($second)->toContain('data-event="secret"')->not->toContain('Domaine des Vignes')
        ->and($third)->toContain('data-event="brunch"')->toContain('Réservé à la famille')->not->toContain('Évènement secret');
});
