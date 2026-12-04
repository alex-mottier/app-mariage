<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Arr;

/*
 * Tâche 18b : les messages de validation et d'authentification de Laravel/Fortify affichés dans les écrans du kit sont
 * en français (locale `fr`, fichiers `lang/fr`).
 */

it('uses the French locale by default', function (): void {
    expect(config('app.locale'))->toBe('fr')
        ->and(config('app.fallback_locale'))->toBe('fr');
});

it('translates every framework validation, auth and password line', function (string $file): void {
    $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
    $french = require lang_path("fr/{$file}.php");

    $missing = array_diff(array_keys(Arr::dot($english)), array_keys(Arr::dot($french)));

    // `custom.*` n'a pas d'exemple à traduire ; `attributes` est notre liste.
    $missing = array_filter($missing, fn (string $key): bool => ! str_starts_with($key, 'custom.') && $key !== 'attributes');

    expect($missing)->toBe([], "lang/fr/{$file}.php misses keys");
})->with(['auth', 'passwords', 'pagination', 'validation']);

it('translates the Fortify and passkeys JSON messages', function (): void {
    $french = json_decode((string) file_get_contents(lang_path('fr.json')), true, flags: JSON_THROW_ON_ERROR);

    foreach (['The provided password was incorrect.', 'The provided two factor authentication code was invalid.', 'Passkey not recognized. It may have been removed from your account.'] as $key) {
        expect($french)->toHaveKey($key);
    }
});

it('shows login and validation errors in French', function (): void {
    User::factory()->create(['email' => 'marie@example.test']);

    $this->post(route('login.store'), ['email' => 'marie@example.test', 'password' => 'faux-mot-de-passe'])
        ->assertSessionHasErrors(['email' => 'Ces identifiants ne correspondent à aucun compte.']);

    $this->post(route('login.store'), [])
        ->assertSessionHasErrors([
            'email' => 'Le champ adresse e-mail est obligatoire.',
            'password' => 'Le champ mot de passe est obligatoire.',
        ]);
});
