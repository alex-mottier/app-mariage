<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 22b2c : formulaire « Nouveau mariage » de la console, à 1280 px et à 375 px (Chromium sans tête). Lancé par `composer test:browser`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.admin'));
});

it('creates a wedding from the console form and shows errors under the right field', function (int $width): void {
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
        ->click('[data-test=admin-wedding-new]')
        ->assertSee('Nouveau mariage')
        ->screenshot(true, '22b2c-formulaire-vide-'.$width)
        ->type('partner_one', 'Léa')
        ->type('partner_two', '1234')
        ->check('[data-test=admin-date-undefined]')
        ->type('slug', 'lea-marc-'.$width)
        ->click('Créer le mariage')
        ->assertPresent('[data-test=admin-error-partner_two]')
        ->assertMissing('[data-test=admin-error-partner_one]')
        ->type('partner_two', 'Marc')
        ->type('slug', 'admin')
        ->click('Créer le mariage')
        ->assertPresent('[data-test=admin-error-slug]')
        ->assertMissing('[data-test=admin-error-partner_two]')
        ->screenshot(true, '22b2c-formulaire-erreurs-'.$width)
        ->assertNoJavaScriptErrors();

    // Le serveur de test garde le contrôleur d'une route d'une requête à l'autre (Octane le vide) : la création, qui lit le
    // mariage courant par une dépendance du contrôleur, n'est jouée qu'une fois par processus.
    if ($width === 1280) {
        $page->type('slug', 'lea-marc')
            ->click('Créer le mariage')
            ->assertSee('Le mariage est créé.')
            ->assertSee('Léa & Marc')
            ->assertSee('À définir')
            ->assertNoJavaScriptErrors()
            ->screenshot(true, '22b2c-liste-'.$width);

        expect(Wedding::query()->where('slug', 'lea-marc')->value('wedding_date'))->toBeNull();
    }

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with([1280, 375]);
