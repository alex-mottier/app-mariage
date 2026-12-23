<?php

declare(strict_types=1);

use App\Domains\Compliance\Internal\PlatformAuditEvent;
use App\Domains\Compliance\Public\PlatformAuditAction;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Models\AdminTotpCredential;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 23a2 (S11, m250, m255, m281, m289) : la session de la console tombe quand le mot de passe ou le code change,
 * ne dure ni plus de 30 min d'inactivité ni plus de 8 h, et les événements du code sont journalisés.
 */

function hardenedUrl(string $path = '/'): string
{
    return 'https://'.config('hosts.admin').$path;
}

function hardenedAdmin(): User
{
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

/** Parcours réel : mot de passe puis code, pour que la session porte ce que le contrôleur y écrit. */
function hardenedSignIn(mixed $test, User $admin, string $secret): void
{
    $test->post(hardenedUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);
    $test->post(hardenedUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])->assertRedirect(route('admin.home'));
    $test->get(hardenedUrl('/'))->assertOk();
}

afterEach(function (): void {
    RateLimiter::clear('admin-login-ip|127.0.0.1');
    Cache::flush();
});

it('closes the console session when the password changes (m250)', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);
    hardenedSignIn($this, $admin, $secret);

    $admin->forceFill(['password' => Hash::make('another-long-password-77')])->save();
    Auth::forgetGuards(); // l'application de test survit aux requêtes : en production, chaque requête relit le compte

    $this->get(hardenedUrl('/'))->assertRedirect(hardenedUrl('/login'));
    $this->get(hardenedUrl('/'))->assertRedirect(hardenedUrl('/login'));
});

it('closes the console session when the second step secret is replaced or removed (m250)', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);
    hardenedSignIn($this, $admin, $secret);

    AdminTotpCredential::query()->where('user_id', $admin->id)->delete();
    ConsoleTotp::enrol($admin);
    Auth::forgetGuards();

    $this->get(hardenedUrl('/'))->assertRedirect(hardenedUrl('/login'));
});

it('keeps the session open while nothing changes', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);
    hardenedSignIn($this, $admin, $secret);

    $this->get(hardenedUrl('/'))->assertOk();
});

it('closes the console session after 30 minutes without activity, and slides while active (m255)', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);
    hardenedSignIn($this, $admin, $secret);

    $this->travel(25)->minutes();
    $this->get(hardenedUrl('/'))->assertOk();
    $this->travel(25)->minutes();
    $this->get(hardenedUrl('/'))->assertOk();
    $this->travel(31)->minutes();
    $this->get(hardenedUrl('/'))->assertRedirect(hardenedUrl('/login'));
});

it('closes the console session after 8 hours even when active, and asks the code again (m255)', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);
    hardenedSignIn($this, $admin, $secret);

    for ($i = 0; $i < 15; $i++) {
        $this->travel(29)->minutes();
        $this->get(hardenedUrl('/'))->assertOk();
    }
    $this->travel(29)->minutes();
    $this->get(hardenedUrl('/'))->assertOk();
    $this->travel(29)->minutes();
    $this->get(hardenedUrl('/'))->assertRedirect(hardenedUrl('/login'));
});

it('does not touch the back-office session lifetime', function (): void {
    expect(config('session.lifetime'))->toBe(120)
        ->and(EnsurePlatformAdmin::IDLE_SECONDS)->toBe(1800)
        ->and(EnsurePlatformAdmin::ABSOLUTE_SECONDS)->toBe(28800);
});

it('audits the second step: enrolment, right code, wrong code (m255)', function (): void {
    $admin = hardenedAdmin();
    $this->post(hardenedUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);

    $this->get(hardenedUrl('/two-factor'));
    $secret = AdminTotpCredential::query()->where('user_id', $admin->id)->sole()->secret;
    $this->post(hardenedUrl('/two-factor'), ['code' => '000000']);
    $this->post(hardenedUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])->assertRedirect();

    expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::TotpEnabled->value)->count())->toBe(1)
        ->and(PlatformAuditEvent::query()->where('action', PlatformAuditAction::TotpChallengeFailed->value)->count())->toBe(1);

    $other = hardenedAdmin();
    $otherSecret = ConsoleTotp::enrol($other);
    $this->flushSession();
    $this->post(hardenedUrl('/login'), ['email' => $other->email, 'password' => 'correct-horse-battery-9']);
    $this->post(hardenedUrl('/two-factor'), ['code' => '000000']);
    $this->post(hardenedUrl('/two-factor'), ['code' => ConsoleTotp::code($otherSecret)])->assertRedirect();

    expect(PlatformAuditEvent::query()->where('action', PlatformAuditAction::TotpChallengeSucceeded->value)->count())->toBe(1)
        ->and(PlatformAuditEvent::query()->where('action', PlatformAuditAction::TotpChallengeFailed->value)->count())->toBe(2)
        ->and(PlatformAuditEvent::query()->where('action', PlatformAuditAction::TotpEnabled->value)->count())->toBe(1);
});

it('never writes the code or the secret in the audit context', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);
    $this->post(hardenedUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);
    $this->post(hardenedUrl('/two-factor'), ['code' => '123456']);

    $event = PlatformAuditEvent::query()->where('action', PlatformAuditAction::TotpChallengeFailed->value)->sole();
    expect($event->context)->toBe([])
        ->and(json_encode($event->getAttributes()))->not->toContain($secret)->not->toContain('123456');
});

it('encrypts the Inertia history on the enrolment page, where the secret is shown (m281)', function (): void {
    $admin = hardenedAdmin();
    $this->post(hardenedUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);

    $this->get(hardenedUrl('/two-factor'))->assertOk()->assertInertia(fn ($page) => $page->component('two-factor-setup', false));
    $page = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])->get(hardenedUrl('/two-factor'));
    expect($page->json('encryptHistory'))->toBeTrue();
});

/** Réponse Inertia suivante sur `/login` : le drapeau `clearHistory` posé par la réponse précédente doit y figurer. */
function hardenedNextPage(mixed $test): mixed
{
    return $test->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])->get(hardenedUrl('/login'));
}

it('asks the browser to clear its history after the right code (A1, m281)', function (): void {
    $admin = hardenedAdmin();
    $secret = ConsoleTotp::enrol($admin);

    // La clé de l'historique chiffré de `/two-factor` (secret, QR) doit disparaître au code juste.
    $this->post(hardenedUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);
    $this->post(hardenedUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])->assertRedirect(route('admin.home'));

    $page = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])->get(hardenedUrl('/'));
    expect($page->json('clearHistory'))->toBeTrue();
});

it('asks the browser to clear its history on logout (A1, m281)', function (): void {
    $admin = hardenedAdmin();
    hardenedSignIn($this, $admin, ConsoleTotp::enrol($admin));

    $this->post(hardenedUrl('/logout'))->assertRedirect(route('admin.login'));

    expect(hardenedNextPage($this)->json('clearHistory'))->toBeTrue();
});

it('asks the browser to clear its history when the session is closed by force (A1, m281)', function (): void {
    $admin = hardenedAdmin();
    hardenedSignIn($this, $admin, ConsoleTotp::enrol($admin));

    $admin->forceFill(['password' => Hash::make('another-long-password-77')])->save();
    Auth::forgetGuards();
    $this->get(hardenedUrl('/'))->assertRedirect(hardenedUrl('/login'));

    expect(hardenedNextPage($this)->json('clearHistory'))->toBeTrue();
});

it('logs a rate limit on the second step apart from the one on the password (m289)', function (): void {
    $admin = hardenedAdmin();
    $this->post(hardenedUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);

    for ($i = 0; $i < 5; $i++) {
        $this->post(hardenedUrl('/two-factor'), ['email' => $admin->email, 'code' => '000000']);
    }
    $this->post(hardenedUrl('/two-factor'), ['email' => $admin->email, 'code' => '000000'])->assertTooManyRequests();

    $blocked = PlatformAuditEvent::query()->where('action', PlatformAuditAction::LoginThrottled->value)->sole();
    // m336 : the password was right, so the account trying codes is known and named on the event.
    expect($blocked->context)->toBe(['limiter' => 'admin-login.totp'])
        ->and($blocked->user_id)->toBe($admin->id);
});
