<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Access\Internal\Membership;
use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Tenancy\WeddingContext;

/*
 * Tâche 18e : où un compte arrive. Un seul mariage : son back-office, jamais la page de choix ; plusieurs : « Mes mariages » ;
 * aucun : un état vide. Même règle après la connexion (`/dashboard`) et sur « Mes mariages ».
 */

function homeUrl(string $path): string
{
    return 'https://'.config('hosts.app').$path;
}

function accountWith(string ...$slugs): User
{
    $user = User::factory()->create();

    foreach ($slugs as $slug) {
        $wedding = Wedding::factory()->create(['slug' => $slug]);
        app(WeddingContext::class)->run($wedding, fn () => Membership::factory()->create(['user_id' => $user->id]));
    }

    return $user;
}

it('sends an account with one wedding straight to its back-office, from the dashboard and from the launcher', function (string $path): void {
    $this->actingAs(accountWith('alpha'))->get(homeUrl($path))->assertRedirect(homeUrl('/w/alpha'));
})->with(['/dashboard', '/weddings']);

it('sends an account with several weddings to the launcher, and shows it the launcher', function (): void {
    $user = accountWith('alpha', 'bravo');

    $this->actingAs($user)->get(homeUrl('/dashboard'))->assertRedirect(homeUrl('/weddings'));
    $this->actingAs($user)->get(homeUrl('/weddings'))->assertOk()->assertInertia(fn ($page) => $page->component('weddings/index'));
});

it('shows an account without wedding a useful empty page, on the dashboard and on the launcher', function (): void {
    $user = accountWith();

    $this->actingAs($user)->get(homeUrl('/dashboard'))->assertOk()->assertInertia(fn ($page) => $page->component('dashboard'));
    $this->actingAs($user)->get(homeUrl('/weddings'))->assertOk()->assertInertia(fn ($page) => $page->component('weddings/index')->where('weddings', []));
});

it('redirects a visitor to the login page', function (string $path): void {
    $this->get(homeUrl($path))->assertRedirect();
})->with(['/dashboard', '/weddings']);

it('never sends an account to a wedding that is not its own', function (): void {
    accountWith('bravo');
    $user = accountWith('alpha');

    $this->actingAs($user)->get(homeUrl('/dashboard'))->assertRedirect(homeUrl('/w/alpha'))->assertRedirectContains('/w/alpha');
    $this->actingAs($user)->get(homeUrl('/w/bravo'))->assertNotFound();
});

it('lands a one-wedding account in its back-office right after the login', function (): void {
    $user = accountWith('alpha');

    $response = $this->post(homeUrl('/login'), ['email' => $user->email, 'password' => 'password']);

    $response->assertRedirect(homeUrl('/dashboard'));
    $this->get(homeUrl('/dashboard'))->assertRedirect(homeUrl('/w/alpha'));
});
