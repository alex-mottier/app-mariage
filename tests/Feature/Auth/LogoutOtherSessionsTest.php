<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\SessionGuard;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

/*
 * 23c4 (S19) : changer ou réinitialiser son mot de passe ferme toutes les autres sessions du compte.
 * Une « autre session » est simulée par une session qui porte l'empreinte du mot de passe d'avant
 * (`password_hash_web`, écrite par `AuthenticateSession` à chaque requête authentifiée).
 */

/** Empreinte du mot de passe telle que `AuthenticateSession` la garde dans la session. */
function sessionPasswordHash(User $user): string
{
    $guard = auth()->guard('web');
    assert($guard instanceof SessionGuard);

    return $guard->hashPasswordForCookie($user->getAuthPassword());
}

/** Repart d'une session vierge, comme un autre appareil. */
function switchDevice(): void
{
    session()->flush();
    auth()->forgetGuards();
}

it('logs out the other sessions when the password is changed, but keeps the current one', function (): void {
    $user = User::factory()->create();
    $oldHash = sessionPasswordHash($user);

    $this->actingAs($user)
        ->withSession(['password_hash_web' => $oldHash, 'auth.password_confirmed_at' => time()])
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect(session('password_hash_web'))->toBe(sessionPasswordHash($user));

    // La session qui a changé le mot de passe reste ouverte.
    $this->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs($user);

    // Une autre session, ouverte avec l'ancien mot de passe, est fermée à sa requête suivante.
    switchDevice();
    $this->actingAs($user)
        ->withSession(['password_hash_web' => $oldHash])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest('web');
});

it('logs out every open session when the password is reset by link', function (): void {
    Notification::fake();

    $user = User::factory()->create();
    $oldHash = sessionPasswordHash($user);

    $this->post(route('password.email'), ['email' => $user->email]);

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

    switchDevice();
    $this->actingAs($user->fresh() ?? $user)
        ->withSession(['password_hash_web' => $oldHash])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest('web');
});

it('keeps a session open while the password does not change', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['password_hash_web' => sessionPasswordHash($user)])
        ->get(route('dashboard'))
        ->assertOk();
    $this->assertAuthenticatedAs($user);
});

it('checks the session password only on the back-office host, never on the console or the wedding sites', function (): void {
    $withCheck = [];
    $withoutCheck = [];

    foreach (Route::getRoutes() as $route) {
        $hasCheck = in_array(AuthenticateSession::class, Route::gatherRouteMiddleware($route), true);
        $domain = (string) $route->getDomain();

        if ($domain === config('hosts.app')) {
            $withCheck[$route->uri()] = $hasCheck;
        } elseif ($domain !== '') {
            $withoutCheck[$route->uri()] = $hasCheck;
        }
    }

    // Back-office, y compris les routes de Fortify (réinitialisation, double authentification, confirmation).
    expect($withCheck)->not->toBeEmpty()
        ->and(array_keys(array_filter($withCheck, fn (bool $has): bool => ! $has)))->toBe([])
        ->and($withoutCheck)->not->toBeEmpty()
        // Console (garde `admin`, empreinte propre : AdminTotp) et sites de mariage (garde `guest`) : jamais.
        ->and(array_keys(array_filter($withoutCheck)))->toBe([]);
});
