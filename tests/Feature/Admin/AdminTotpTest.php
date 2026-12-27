<?php

declare(strict_types=1);

pest()->group('front');

use App\Models\AdminTotpCredential;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Tâche 23a1 (S11, m251) : le code à deux étapes est obligatoire pour entrer dans la console, vérifié dans la session de
 * `admin.` (jamais hérité de `app.`), son secret est chiffré et séparé des colonnes Fortify du back-office.
 */

function totpConsoleUrl(string $path = '/'): string
{
    return 'https://'.config('hosts.admin').$path;
}

function totpAdmin(): User
{
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

function passwordStep(mixed $test, User $user): void
{
    $test->post(totpConsoleUrl('/login'), ['email' => $user->email, 'password' => 'correct-horse-battery-9'])
        ->assertRedirect(route('admin.totp'));
}

afterEach(function (): void {
    RateLimiter::clear('admin-login-ip|127.0.0.1');
    Cache::flush();
});

it('keeps the console closed after the password alone and asks for the second step', function (): void {
    $admin = totpAdmin();
    ConsoleTotp::enrol($admin);

    passwordStep($this, $admin);

    expect(Auth::guard('admin')->check())->toBeFalse();
    $this->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));
    $this->get(totpConsoleUrl('/two-factor'))->assertOk()->assertInertia(fn ($page) => $page->component('two-factor-challenge', false));
});

it('forces enrolment: an admin without a confirmed secret sees the QR and cannot enter without confirming', function (): void {
    $admin = totpAdmin();

    passwordStep($this, $admin);

    $this->get(totpConsoleUrl('/two-factor'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('two-factor-setup', false)
        ->where('qr', fn ($qr) => str_starts_with((string) $qr, 'data:image/svg+xml;base64,'))
        ->has('secret'));

    $this->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));
    $this->post(totpConsoleUrl('/two-factor'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));
    expect(AdminTotpCredential::query()->whereNotNull('confirmed_at')->count())->toBe(0);
});

it('confirms the enrolment with a right code, signs in, and asks for the code on the next sign in', function (): void {
    $admin = totpAdmin();
    passwordStep($this, $admin);

    $this->get(totpConsoleUrl('/two-factor'));
    $secret = AdminTotpCredential::query()->where('user_id', $admin->id)->sole()->secret;

    $this->post(totpConsoleUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])->assertRedirect(route('admin.home'));
    $this->get(totpConsoleUrl('/'))->assertOk();
    expect(ConsoleTotp::totp()->isEnrolled($admin))->toBeTrue();

    $this->post(totpConsoleUrl('/logout'));
    $this->travel(31)->seconds();
    passwordStep($this, $admin);
    $this->get(totpConsoleUrl('/two-factor'))->assertInertia(fn ($page) => $page->component('two-factor-challenge', false));
});

it('refuses a wrong code, and a code that was already used', function (): void {
    $admin = totpAdmin();
    $secret = ConsoleTotp::enrol($admin);

    passwordStep($this, $admin);
    $this->post(totpConsoleUrl('/two-factor'), ['code' => '123456'])->assertSessionHasErrors('code');
    $this->post(totpConsoleUrl('/two-factor'), ['code' => 'abcdef'])->assertSessionHasErrors('code');
    $this->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));

    $code = ConsoleTotp::code($secret);
    $this->post(totpConsoleUrl('/two-factor'), ['code' => $code])->assertRedirect(route('admin.home'));

    $this->post(totpConsoleUrl('/logout'));
    passwordStep($this, $admin);
    $this->post(totpConsoleUrl('/two-factor'), ['code' => $code])->assertSessionHasErrors('code');
});

it('drops the pending sign in after five wrong codes', function (): void {
    $admin = totpAdmin();
    ConsoleTotp::enrol($admin);
    passwordStep($this, $admin);

    foreach (range(1, 4) as $_) {
        $this->post(totpConsoleUrl('/two-factor'), ['code' => '111111'])->assertSessionHasErrors('code');
    }
    $this->post(totpConsoleUrl('/two-factor'), ['code' => '111111'])->assertRedirect(totpConsoleUrl('/login'));

    $this->get(totpConsoleUrl('/two-factor'))->assertRedirect(totpConsoleUrl('/login'));
});

it('limits wrong codes per account whatever the session or the IP (A1)', function (): void {
    $admin = totpAdmin();
    $secret = ConsoleTotp::enrol($admin);

    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4'] as $ip) {
        $client = test()->withServerVariables(['REMOTE_ADDR' => $ip]);
        foreach (range(1, 4) as $_) {
            $client->post(totpConsoleUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);
            $client->post(totpConsoleUrl('/two-factor'), ['code' => '111111']);
        }
    }

    $client = test()->withServerVariables(['REMOTE_ADDR' => '10.0.0.5']);
    $client->post(totpConsoleUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9'])
        ->assertRedirect(route('admin.totp'));
    $client->post(totpConsoleUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])
        ->assertRedirect(totpConsoleUrl('/login'));
    $client->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));
});

it('does not take the second step without a right password first', function (): void {
    $admin = totpAdmin();
    $secret = ConsoleTotp::enrol($admin);

    $this->post(totpConsoleUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])->assertRedirect(totpConsoleUrl('/login'));
    $this->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));
});

it('does not open the console to an admin guard opened without the second step (cookie replay)', function (): void {
    $admin = totpAdmin();
    ConsoleTotp::enrol($admin);

    // Session `admin` ouverte sans repère de code : refusée et fermée.
    $this->actingAs($admin, 'admin')->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));

    // Session de la console après le mot de passe seul : le cookie rejoué n'ouvre rien.
    $this->flushSession();
    passwordStep($this, $admin);
    $this->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));
});

it('does not count a second step done on app. (Fortify two_factor columns, web session)', function (): void {
    $admin = totpAdmin();
    $admin->forceFill([
        'two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-one'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    // Connexion `app.` complète, code Fortify compris, puis même navigateur sur `admin.` : fermée.
    $this->actingAs($admin, 'web')->withSession(['login.id' => $admin->id])
        ->get(totpConsoleUrl('/'))->assertRedirect(totpConsoleUrl('/login'));

    // Même avec un TOTP Fortify confirmé, la console exige son propre secret : sans lui, activation.
    passwordStep($this, $admin);
    $this->get(totpConsoleUrl('/two-factor'))->assertInertia(fn ($page) => $page->component('two-factor-setup', false));
    expect(ConsoleTotp::totp()->isEnrolled($admin))->toBeFalse();
});

it('stores the secret encrypted and never exposes it in a model array', function (): void {
    $admin = totpAdmin();
    $secret = ConsoleTotp::enrol($admin);

    $raw = (string) DB::table('admin_totp_credentials')->where('user_id', $admin->id)->value('secret');

    expect($raw)->not->toBe($secret)->and($raw)->not->toContain($secret)
        ->and(AdminTotpCredential::query()->sole()->secret)->toBe($secret)
        ->and(AdminTotpCredential::query()->sole()->toArray())->not->toHaveKey('secret');
});

it('cannot be disabled or reset from app. (m251)', function (): void {
    $admin = totpAdmin();
    $secret = ConsoleTotp::enrol($admin);
    $before = DB::table('admin_totp_credentials')->where('user_id', $admin->id)->first();

    // Parcours de `app.` : activation puis désactivation Fortify, avec confirmation du mot de passe.
    $app = 'https://'.config('hosts.app');
    $this->actingAs($admin, 'web')->withSession(['auth.password_confirmed_at' => time()]);
    $this->postJson($app.'/user/two-factor-authentication')->assertSuccessful();
    $this->postJson($app.'/user/two-factor-recovery-codes');
    $this->deleteJson($app.'/user/two-factor-authentication')->assertSuccessful();

    $after = DB::table('admin_totp_credentials')->where('user_id', $admin->id)->first();
    expect($after)->toEqual($before)
        ->and(ConsoleTotp::totp()->isEnrolled($admin->fresh()))->toBeTrue()
        ->and(ConsoleTotp::totp()->verify($admin->fresh(), ConsoleTotp::code($secret)))->toBeTrue();
});

it('shows the enrolled secret only during the enrolment, never once confirmed', function (): void {
    $admin = totpAdmin();
    ConsoleTotp::enrol($admin);

    expect(ConsoleTotp::totp()->pendingEnrollment($admin))->toBeNull();
});
