<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 22b2b : la page « Mariages » de la console, à 1280 px et à 375 px (Chromium sans tête). Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.admin'));
});

it('lists the weddings by names and date from the console navigation', function (int $width): void {
    (new Wedding(['slug' => 'demo', 'partner_one' => 'Léa', 'partner_two' => 'Marc', 'wedding_date' => '2027-06-13']))->save();
    (new Wedding(['slug' => 'autre', 'partner_one' => 'Sofia', 'partner_two' => 'Nathan']))->save();

    $admin = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $admin->forceFill(['is_platform_admin' => true])->save();
    $secret = ConsoleTotp::enrol($admin);

    $page = visit('/login')->on()->resize($width, 812)
        ->type('email', $admin->email)
        ->type('password', 'correct-horse-battery-9')
        ->click('Se connecter')
        ->assertSee('Saisissez le code à 6 chiffres')
        ->type('code', ConsoleTotp::code($secret))
        ->click('Valider')
        ->assertSee('Vous êtes connecté à la console plateforme')
        ->click('[data-test=admin-nav-weddings]')
        ->assertSee('Léa & Marc')
        ->assertSee('Sofia & Nathan')
        ->assertSee('À définir')
        ->assertDontSee('demo')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '22b2b-liste-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with([1280, 375]);
