<?php

declare(strict_types=1);

use App\Models\User;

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

    $page->type('email', $admin->email)
        ->type('password', 'correct-horse-battery-9')
        ->click('Se connecter')
        ->assertSee('Vous êtes connecté à la console plateforme')
        ->assertNoJavaScriptErrors();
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
