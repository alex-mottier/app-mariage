<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/*
 * S19 (énumération des comptes) : « mot de passe oublié » répond la même chose, avec le même statut HTTP, qu'un compte
 * existe ou non. Le refus du broker pour un compte récemment servi (`passwords.throttled`) ne concerne qu'un compte
 * existant : il est neutralisé aussi. La réinitialisation avec une adresse inconnue ne le révèle pas davantage.
 */

beforeEach(function (): void {
    Notification::fake();
});

function requestResetLink(string $email, bool $json = false): TestResponse
{
    $request = test()->from(route('password.request'));

    return $json
        ? $request->postJson(route('password.email'), ['email' => $email])
        : $request->post(route('password.email'), ['email' => $email]);
}

/**
 * @return array{status: int, location: string|null, flash: mixed, errors: bool, old_input: bool, error: mixed}
 */
function resetLinkFingerprint(TestResponse $response): array
{
    return [
        'status' => $response->getStatusCode(),
        'location' => $response->headers->get('Location'),
        'flash' => session('status'),
        'errors' => session()->has('errors'),
        'old_input' => session()->hasOldInput(),
        'error' => session('errors'),
    ];
}

it('answers the same way whether the account exists or not', function (): void {
    $user = User::factory()->create(['email' => 'membre@example.com']);

    $known = resetLinkFingerprint(requestResetLink($user->email));
    session()->flush();
    $unknown = resetLinkFingerprint(requestResetLink('inconnu@example.com'));

    expect($unknown)->toBe($known)
        ->and($known['status'])->toBe(302)
        ->and($known['errors'])->toBeFalse()
        ->and($known['flash'])->toBe(__('passwords.sent'));
    Notification::assertSentTo($user, QueuedResetPassword::class);
    Notification::assertSentTimes(QueuedResetPassword::class, 1);
});

it('answers the same way in JSON whether the account exists or not', function (): void {
    $user = User::factory()->create();

    $known = requestResetLink($user->email, json: true);
    $unknown = requestResetLink('inconnu@example.com', json: true);

    expect($unknown->getStatusCode())->toBe($known->getStatusCode())->toBe(200)
        ->and($unknown->json())->toBe($known->json())->toBe(['message' => __('passwords.sent')]);
});

it('does not reveal an account through the per-account broker throttle', function (): void {
    $user = User::factory()->create();

    requestResetLink($user->email);
    session()->flush();
    $again = resetLinkFingerprint(requestResetLink($user->email));
    session()->flush();
    $unknown = resetLinkFingerprint(requestResetLink('inconnu@example.com'));

    expect($again)->toBe($unknown);
    Notification::assertSentTimes(QueuedResetPassword::class, 1);
});

it('uses a message that does not say whether an account exists', function (): void {
    expect(__('passwords.sent'))->toStartWith('Si un compte')
        ->and(__('passwords.user'))->toBe(__('passwords.token'));
});

it('does not reveal an unknown address on the reset form either', function (): void {
    $unknown = test()->from(route('password.reset', 'bad-token'))->post(route('password.update'), [
        'token' => 'bad-token', 'email' => 'inconnu@example.com', 'password' => 'correct-horse-battery-9', 'password_confirmation' => 'correct-horse-battery-9',
    ]);
    $unknown->assertSessionHasErrors(['email' => __('passwords.token')]);
    session()->flush();
    $user = User::factory()->create();
    $known = test()->from(route('password.reset', 'bad-token'))->post(route('password.update'), [
        'token' => 'bad-token', 'email' => $user->email, 'password' => 'correct-horse-battery-9', 'password_confirmation' => 'correct-horse-battery-9',
    ]);

    $known->assertSessionHasErrors(['email' => __('passwords.token')]);
    expect($unknown->getStatusCode())->toBe($known->getStatusCode());
});
