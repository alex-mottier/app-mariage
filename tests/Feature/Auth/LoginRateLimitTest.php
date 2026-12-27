<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/*
 * S19 (bourrage d'identifiants) : 5 tentatives par minute et par couple IP + e-mail, à l'usage réel (aucune
 * manipulation du compteur). Une 6e tentative est refusée même avec le bon mot de passe.
 */

beforeEach(function (): void {
    RateLimiter::clear('login');
});

function attemptLogin(string $email, string $password = 'wrong-password', string $ip = '203.0.113.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('login.store'), ['email' => $email, 'password' => $password]);
}

it('blocks the sixth attempt of the minute for the same IP and e-mail, even with the right password', function (): void {
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);

    foreach (range(1, 5) as $attempt) {
        attemptLogin($user->email)->assertSessionHasErrors('email');
    }

    attemptLogin($user->email)->assertTooManyRequests();
    attemptLogin($user->email, 'correct-horse-battery-9')->assertTooManyRequests();
    $this->assertGuest();
});

it('counts the e-mail without regard to case', function (): void {
    $user = User::factory()->create(['email' => 'membre@example.com']);

    foreach (range(1, 5) as $attempt) {
        attemptLogin($user->email);
    }

    attemptLogin('MEMBRE@Example.com')->assertTooManyRequests();
});

it('does not block another e-mail or another IP', function (): void {
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);

    foreach (range(1, 5) as $attempt) {
        attemptLogin($user->email);
    }

    attemptLogin('autre@example.com')->assertSessionHasErrors('email');
    attemptLogin($user->email, 'correct-horse-battery-9', '203.0.113.8')->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

it('does not fail when the e-mail is not a string (m254)', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post(route('login.store'), ['email' => ['x'], 'password' => 'wrong-password'])
        ->assertRedirect()
        ->assertSessionHasErrors('email');
});
