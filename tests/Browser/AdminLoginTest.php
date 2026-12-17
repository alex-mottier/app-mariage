<?php

declare(strict_types=1);

use App\Models\AdminTotpCredential;
use App\Models\User;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 22a : connexion de la console `admin.` dans un vrai navigateur, à 1280 px et à 375 px (Chromium sans tête). Lancé par
 * `composer test:browser`, hors de `php artisan test`.
 */

beforeEach(function (): void {
    pest()->browser()->withHost(config('hosts.admin'));
});

it('shows the login screen without sideways scrolling and signs a platform admin in', function (int $width): void {
    $admin = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $admin->forceFill(['is_platform_admin' => true])->save();

    $page = visit('/')->on()->resize($width, 812);

    $page->assertSee('Connexion à la console plateforme')
        ->assertNoJavaScriptErrors();

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    // Sans secret confirmé, l'entrée passe par l'activation (QR et code), puis la console s'ouvre.
    $page->type('email', $admin->email)
        ->type('password', 'correct-horse-battery-9')
        ->click('Se connecter')
        ->assertSee('Activez le code à deux étapes')
        ->assertPresent('img[alt^="QR"]')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, '23a1-activation-'.$width);

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $secret = AdminTotpCredential::query()->where('user_id', $admin->id)->sole()->secret;

    $page->type('code', ConsoleTotp::code($secret))
        ->click('Activer et entrer')
        ->assertSee('Vous êtes connecté à la console plateforme')
        ->assertNoJavaScriptErrors();
})->with([1280, 375]);

it('asks for the code of an enrolled admin and refuses a wrong one', function (int $width): void {
    $admin = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $admin->forceFill(['is_platform_admin' => true])->save();
    $secret = ConsoleTotp::enrol($admin);

    $page = visit('/login')->on()->resize($width, 812)
        ->type('email', $admin->email)
        ->type('password', 'correct-horse-battery-9')
        ->click('Se connecter')
        ->assertSee('Saisissez le code à 6 chiffres')
        ->assertNoJavaScriptErrors();

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();

    $page->type('code', '000000')
        ->click('Valider')
        ->assertPresent('[data-test=admin-totp-error]')
        ->screenshot(true, '23a1-defi-'.$width);

    $page->type('code', ConsoleTotp::code($secret))
        ->click('Valider')
        ->assertSee('Vous êtes connecté à la console plateforme');
})->with([1280, 375]);

it('shows one error for a wrong password and stays on the login screen', function (): void {
    $admin = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $admin->forceFill(['is_platform_admin' => true])->save();

    visit('/login')->on()->resize(375, 812)
        ->type('email', $admin->email)
        ->type('password', 'wrong-password-123')
        ->click('Se connecter')
        ->assertPresent('[data-test=admin-login-error]')
        ->assertSee('Connexion à la console plateforme');
});
