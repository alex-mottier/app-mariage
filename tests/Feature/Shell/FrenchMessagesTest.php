<?php

declare(strict_types=1);

pest()->group('front');

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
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

it('words the login throttle message without an agreed number', function (): void {
    foreach ([1, 2, 45] as $seconds) {
        expect(trans('auth.throttle', ['seconds' => $seconds, 'minutes' => 1]))
            ->toBe('Trop de tentatives de connexion. Patientez un instant avant de réessayer.');
    }
});

it('renders the email verification and password reset mails in French', function (): void {
    $user = User::factory()->create();

    $verify = (new VerifyEmail)->toMail($user);
    $reset = (new ResetPassword('jeton'))->toMail($user);

    expect($verify->subject)->toBe('Vérifiez votre adresse e-mail')
        ->and($verify->actionText)->toBe('Vérifier mon adresse e-mail')
        ->and($verify->introLines)->toBe(['Cliquez sur le bouton ci-dessous pour vérifier votre adresse e-mail.'])
        ->and($verify->outroLines)->toBe(['Si vous n’avez pas créé de compte, vous n’avez rien à faire.'])
        ->and($reset->subject)->toBe('Réinitialisation de votre mot de passe')
        ->and($reset->actionText)->toBe('Réinitialiser le mot de passe')
        ->and($reset->outroLines[0])->toContain('expire dans')
        ->and($reset->outroLines[1])->toBe('Si vous n’avez pas demandé cette réinitialisation, vous n’avez rien à faire.');

    $html = (string) $verify->render();

    expect($html)->toContain('Bonjour,')->and($html)->toContain('Cordialement,')
        ->and($html)->toContain('Si le bouton « Vérifier mon adresse e-mail » ne fonctionne pas');
});

it('keeps a light quiet zone around the two-factor QR code', function (): void {
    $source = (string) file_get_contents(resource_path('js/components/two-factor-setup-modal.tsx'));

    expect($source)->toMatch('/bg-white p-4 \[&_svg\]:size-full/')
        ->and($source)->not->toMatch('/invert\(|filter:/');
});

it('uses one wording for settings and for account creation', function (): void {
    $app = (string) file_get_contents(resource_path('js/i18n/fr/app.ts'));
    $shell = (string) file_get_contents(resource_path('js/i18n/fr/shell.ts'));
    $auth = (string) file_get_contents(resource_path('js/i18n/fr/auth.ts'));

    expect($shell)->toContain("'shell.user.settings': 'Réglages'")->not->toContain('Paramètres')
        ->and($app)->not->toContain('Paramètres')
        ->and($app)->toContain("'welcome.register': 'Créer un compte'")
        ->and($auth)->toContain("'auth.register.submit': 'Créer un compte'");
});
