<?php

declare(strict_types=1);

use App\Auth\BrowserLabel;
use App\Auth\KnownDevices;
use App\Models\KnownDevice;
use App\Models\User;
use App\Notifications\NewDeviceLogin;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/*
 * S19 (23c1) : un e-mail prévient le titulaire d'un compte à chaque connexion depuis un appareil jamais vu. Un appareil
 * est reconnu par un cookie aléatoire propre au navigateur, dont seule l'empreinte est gardée en base (`known_devices`).
 */

const FIREFOX_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.5; rv:133.0) Gecko/20100101 Firefox/133.0';

beforeEach(function (): void {
    RateLimiter::clear('login');
    Notification::fake();
});

function loginAs(User $user, ?string $deviceCookie = null): TestResponse
{
    if (Auth::guard('web')->check()) {
        Auth::guard('web')->logout();
    }
    Auth::forgetGuards();
    $test = test();
    if ($deviceCookie !== null) {
        $test->withCookie(KnownDevices::COOKIE, $deviceCookie);
    }

    return $test->withHeader('User-Agent', FIREFOX_MAC)
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
}

it('alerts the account holder on a login from a device never seen', function (): void {
    $user = User::factory()->create();

    $response = loginAs($user);

    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, NewDeviceLogin::class, fn (NewDeviceLogin $n): bool => $n->browser === 'Firefox sur macOS');
    expect($response->getCookie(KnownDevices::COOKIE)?->getValue())->toBeString()
        ->and(KnownDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('sends nothing on a login from a device already known', function (): void {
    $user = User::factory()->create();
    $token = loginAs($user)->getCookie(KnownDevices::COOKIE)?->getValue();
    Notification::fake();

    loginAs($user, $token);

    $this->assertAuthenticatedAs($user);
    Notification::assertNothingSent();
    expect(KnownDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('never stores the device token in clear', function (): void {
    $user = User::factory()->create();
    $token = (string) loginAs($user)->getCookie(KnownDevices::COOKIE)?->getValue();

    $device = KnownDevice::query()->where('user_id', $user->id)->sole();

    expect($device->token_hash)->not->toBe($token)
        ->and($device->token_hash)->toBe(hash('sha256', $token));
});

it('alerts another account logging in from a browser known for someone else', function (): void {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $token = loginAs($alice)->getCookie(KnownDevices::COOKIE)?->getValue();
    Notification::fake();

    loginAs($bob, $token);

    Notification::assertSentTo($bob, NewDeviceLogin::class);
    Notification::assertNotSentTo($alice, NewDeviceLogin::class);
});

it('treats a forged device cookie as a new device and replaces it', function (): void {
    $user = User::factory()->create();

    $response = loginAs($user, 'not-a-device-token');

    Notification::assertSentTo($user, NewDeviceLogin::class);
    expect($response->getCookie(KnownDevices::COOKIE)?->getValue())->not->toBe('not-a-device-token');
});

it('sends nothing on a failed login', function (): void {
    $user = User::factory()->create();

    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    $this->assertGuest();
    Notification::assertNothingSent();
    expect(KnownDevice::query()->count())->toBe(0);
});

it('waits for the two-step code before alerting', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    loginAs($user);

    $this->assertGuest();
    Notification::assertNothingSent();
});

it('does not alert on the login that follows registration, and knows that browser afterwards', function (): void {
    $response = test()->withHeader('User-Agent', FIREFOX_MAC)->post(route('register.store'), [
        'name' => 'Nouvelle Mariée',
        'email' => 'nouvelle@example.com',
        'password' => 'correct-horse-battery-9',
        'password_confirmation' => 'correct-horse-battery-9',
    ]);

    $user = User::query()->where('email', 'nouvelle@example.com')->sole();
    Notification::assertNotSentTo($user, NewDeviceLogin::class);
    expect(KnownDevice::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and($response->getCookie(KnownDevices::COOKIE)?->getValue())->toBeString();
});

it('writes a mail with the date, the browser and what to do, without IP address nor link', function (): void {
    $user = User::factory()->create();
    $notification = new NewDeviceLogin(CarbonImmutable::parse('2026-12-23 13:05:00', 'UTC'), 'Firefox sur macOS');

    $mail = $notification->toMail($user);
    $html = (string) $mail->render();
    $text = view('mail.new-device-login-text', $mail->viewData)->render();

    expect($mail->subject)->toBe('Nouvelle connexion à votre compte')
        ->and($notification->via($user))->toBe(['mail']);
    foreach ([$html, $text] as $body) {
        expect($body)->toContain('23 décembre 2026 à 14:05')
            ->toContain('Firefox sur macOS')
            ->toContain('mot de passe')
            ->toContain('code à deux étapes')
            ->not->toContain('http')
            ->not->toContain('href')
            ->not->toContain('127.0.0.1')
            ->not->toMatch('/\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}/');
    }
});

it('labels the browser roughly, never with the raw user agent', function (?string $agent, string $label): void {
    expect(BrowserLabel::describe($agent))->toBe($label);
})->with([
    [FIREFOX_MAC, 'Firefox sur macOS'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Edge sur Windows'],
    ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', 'Chrome sur Android'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari sur iOS'],
    ['curl/8.4.0', 'navigateur inconnu'],
    [null, 'navigateur inconnu'],
]);

/*
 * m26 : un job resté en file avant le passage des comptes aux UUID porte un `User` sérialisé avec son ancien id entier.
 * Sous Postgres, le recharger comparait cet entier à une colonne `uuid` (erreur 22P02) : le job échouait en boucle. Il
 * est désormais supprimé proprement, sans erreur ni ligne dans `failed_jobs`.
 */
it('drops cleanly a queued alert that carries a user with a legacy integer id', function (): void {
    config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false]);
    Notification::swap(new ChannelManager(app()));
    $user = User::factory()->create();
    Queue::connection('database')->push(new SendQueuedNotifications(
        $user,
        new NewDeviceLogin(CarbonImmutable::now(), 'Firefox sur macOS'),
        ['mail'],
    ));

    $job = DB::table('jobs')->sole();
    $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
    $legacy = str_replace('s:36:"'.$user->id.'"', 'i:5', $payload['data']['command'], $replaced);
    expect($replaced)->toBe(1);
    $payload['data']['command'] = $legacy;
    DB::table('jobs')->where('id', $job->id)->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();

    expect(DB::table('failed_jobs')->value('exception'))->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0);
});
