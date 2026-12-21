<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use PragmaRX\Google2FA\Google2FA;

/*
 * S19 (23b) : double authentification des mariés, activée depuis les réglages. Secret et codes de secours chiffrés en
 * base ; un code de secours ne sert qu'une fois.
 */

beforeEach(function (): void {
    RateLimiter::clear('login');
    RateLimiter::clear('two-factor');
});

/** Compte avec un code à deux étapes confirmé, activé par les actions du kit. */
function coupleWithTwoFactor(): User
{
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);

    app(EnableTwoFactorAuthentication::class)($user);
    $user->refresh();

    $secret = decrypt($user->two_factor_secret);
    app(ConfirmTwoFactorAuthentication::class)($user, (new Google2FA)->getCurrentOtp($secret));

    return $user->refresh();
}

it('offers the two-step code to a couple in their security settings', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/security')
            ->where('canManageTwoFactor', true)
            ->where('twoFactorEnabled', false));
});

it('enables the code from the settings and stores the secret and the recovery codes encrypted', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->postJson(route('two-factor.enable'))
        ->assertSuccessful();

    $user->refresh();
    $secret = decrypt($user->two_factor_secret);
    $codes = json_decode((string) decrypt($user->two_factor_recovery_codes), true, flags: JSON_THROW_ON_ERROR);

    expect($codes)->toHaveCount(8);

    // Ce que la base contient : ni le secret ni un code de secours en clair.
    $storedSecret = $user->getRawOriginal('two_factor_secret');
    $storedCodes = $user->getRawOriginal('two_factor_recovery_codes');

    expect($storedSecret)->not->toContain($secret)
        ->and($storedCodes)->not->toContain($codes[0])
        ->and($storedCodes)->not->toContain('recovery');
});

it('lets a couple in with a recovery code only once', function (): void {
    $user = coupleWithTwoFactor();
    $code = json_decode((string) decrypt($user->two_factor_recovery_codes), true, flags: JSON_THROW_ON_ERROR)[0];

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'correct-horse-battery-9'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertRedirect();
    $this->assertAuthenticatedAs($user);

    // Le code est consommé : remplacé par un nouveau, absent de la liste chiffrée.
    $remaining = json_decode((string) decrypt($user->refresh()->two_factor_recovery_codes), true, flags: JSON_THROW_ON_ERROR);
    expect($remaining)->toHaveCount(8)->not->toContain($code);

    // Nouvelle session : le même code est refusé.
    $this->post(route('logout'));
    $this->flushSession();
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'correct-horse-battery-9'])
        ->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['recovery_code' => $code])
        ->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

it('refuses a wrong two-step code', function (): void {
    $user = coupleWithTwoFactor();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'correct-horse-battery-9']);
    $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();
});
