<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Core\Internal\Wedding;
use Tests\Support\Blocks\DemoSite;
use Tests\Support\Ssr\GuestSsrServer;

/*
 * Tâche 17 (ADR 005), « en local dans les conditions de prod » : le site invité est rendu côté serveur par SON bundle
 * SSR (serveur Node réel, compilé pour le test), avec les événements du foyer fournis par le DataProvider.
 * Contenu visible JS désactivé : on lit le HTML tel que le serveur le renvoie, sans exécuter aucun script.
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
    DemoSite::register(app());
    $ssr = guestSsr();
    config([
        'inertia.ssr.enabled' => true,
        'inertia.ssr.ensure_bundle_exists' => true,
        'inertia.ssr.guest_url' => $ssr->url(),
        'inertia.ssr.guest_bundle' => $ssr->bundle(),
        // Le serveur du back-office n'existe pas dans ce test : toute requête vers lui échouerait.
        'inertia.ssr.url' => 'http://127.0.0.1:1',
    ]);
    Wedding::factory()->published()->create(['slug' => 'demo']);
    Wedding::factory()->published()->create(['slug' => 'autre']);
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
