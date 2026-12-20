<?php

declare(strict_types=1);

use App\Domains\Compliance\Public\Actions\SyncConsentTexts;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 44b : le pied de page du site du mariage mène à la page de confidentialité, à 375 px et 1280 px. Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    $ab = TenantAB::fresh();
    $ab->actAsA();
    pest()->browser()->withHost($ab->a->slug.'.'.config('hosts.guest_domain'));
    app(SyncConsentTexts::class)();
});

it('reaches the privacy page from the footer of the home page and comes back', function (int $width, int $height): void {
    $page = visit('/')->on()->desktop()->resize($width, $height);
    $page->assertNoJavaScriptErrors()->screenshot(false, '44b-accueil-'.$width);

    $page->click('a[href="/confidentialite"]')->assertPathIs('/confidentialite')->assertSee('Confidentialité')->assertSee('Textes de consentement en vigueur')
        ->assertSee('Version 1')->assertSee('avec leur accord')->assertNoJavaScriptErrors()->screenshot(false, '44b-confidentialite-'.$width);

    $page->click('a[href="/"]')->assertPathIs('/')->assertNoJavaScriptErrors();
})->with([[375, 800], [1280, 800]]);
