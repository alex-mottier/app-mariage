<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 22c3 : fiche d'un mariage dans la console et lien des mariés affiché une seule fois, à 1280 px et à 375 px (Chromium sans tête).
 * Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.admin'));
});

it('opens the wedding from the list and shows the couple link once', function (int $width): void {
    (new Wedding(['slug' => 'lea-et-marc', 'partner_one' => 'Léa', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13']))->save();

    $admin = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $admin->forceFill(['is_platform_admin' => true])->save();
    $secret = ConsoleTotp::enrol($admin);

    $page = visit('/login')->on()->resize($width, 812)
        ->type('email', $admin->email)
        ->type('password', 'correct-horse-battery-9')
        ->click('Se connecter')
        ->type('code', ConsoleTotp::code($secret))
        ->click('Valider')
        ->click('[data-test=admin-nav-weddings]')
        ->click('[data-test=admin-wedding-open]')
        ->assertSee('Lien d’accès des mariés')
        ->assertSee('13 juin 2027')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '22c3-fiche-'.$width)
        ->click('[data-test=admin-access-link-generate]')
        ->assertSee('Copiez ce lien maintenant')
        ->assertPresent('[data-test=admin-access-link-url]')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '22c3-lien-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($page->script('() => document.querySelector("[data-test=admin-access-link-url]").value'))->toContain('/invitation/');

    // Rechargement : le lien a disparu (état local).
    $page->navigate('/weddings/lea-et-marc')->assertDontSee('Copiez ce lien maintenant')->assertMissing('[data-test=admin-access-link-url]');
})->with([1280, 375]);
