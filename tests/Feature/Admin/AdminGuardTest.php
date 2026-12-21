<?php

declare(strict_types=1);

pest()->group('front');

use App\Auth\AdminGuard;
use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Public\MembershipPreset;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Tests\Support\Admin\ConsoleTotp;
use Tests\Support\Tenancy\TenantAB;

/*
 * Tâche 22a (S11) : la console `admin.` a son propre garde d'authentification (`admin`), distinct de `web`, sans
 * « Se souvenir de moi », réservé à `is_platform_admin`. Une session ou un cookie du back-office n'y ouvre rien.
 */

function consoleUrl(string $path = '/'): string
{
    return 'https://'.config('hosts.admin').$path;
}

function consolePlatformAdmin(string $password = 'correct-horse-battery-9'): User
{
    $user = User::factory()->create(['password' => $password]);
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

/** Ouvre la console comme après mot de passe et code à deux étapes (le détail du parcours : AdminTotpTest). */
function consoleSignedIn(mixed $test, User $admin): void
{
    ConsoleTotp::enrol($admin);
    $test->actingAs($admin, 'admin')->withSession(ConsoleTotp::verifiedSession($admin));
}

it('sends a visitor of the console to the admin login, never to the back-office login', function (): void {
    $this->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});

it('renders the admin login screen without authentication', function (): void {
    $this->get(consoleUrl('/login'))->assertOk()->assertInertia(fn ($page) => $page->component('login', false));
});

it('registers a dedicated session guard `admin`, distinct from `web` and without remember me', function (): void {
    expect(config('auth.guards.admin.driver'))->toBe('admin-session')
        ->and(Auth::guard('admin'))->toBeInstanceOf(AdminGuard::class)
        ->and(Auth::guard('admin')->getName())->not->toBe(Auth::guard('web')->getName())
        ->and(Auth::guard('admin')->getRecallerName())->not->toBe(Auth::guard('web')->getRecallerName());
});

it('lets a platform admin sign in and reach the console home', function (): void {
    $admin = consolePlatformAdmin();
    $secret = ConsoleTotp::enrol($admin);

    $this->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9'])
        ->assertRedirect(route('admin.totp'));
    $this->post(consoleUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)])->assertRedirect(route('admin.home'));

    $this->get(consoleUrl('/'))->assertOk()->assertInertia(fn ($page) => $page->component('home', false));
});

it('refuses an account that is not a platform admin, with the same answer as a wrong password', function (): void {
    $user = User::factory()->create(['password' => 'correct-horse-battery-9']);
    $admin = consolePlatformAdmin();

    $notAdmin = $this->post(consoleUrl('/login'), ['email' => $user->email, 'password' => 'correct-horse-battery-9']);
    $wrong = $this->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'wrong-password-123']);
    $unknown = $this->post(consoleUrl('/login'), ['email' => 'nobody@example.com', 'password' => 'correct-horse-battery-9']);

    foreach ([$notAdmin, $wrong, $unknown] as $response) {
        $response->assertSessionHasErrors('email');
        expect(Auth::guard('admin')->check())->toBeFalse();
    }

    expect($notAdmin->getSession()->get('errors')->get('email'))->toBe($wrong->getSession()->get('errors')->get('email'))
        ->and($unknown->getSession()->get('errors')->get('email'))->toBe($wrong->getSession()->get('errors')->get('email'));
    $this->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});

it('does not open the console to a platform admin signed in on the back-office (web guard)', function (): void {
    $admin = consolePlatformAdmin();

    $this->actingAs($admin, 'web')->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});

it('rejects the console to an account whose platform admin flag was removed after sign in', function (): void {
    $admin = consolePlatformAdmin();
    consoleSignedIn($this, $admin);

    $this->get(consoleUrl('/'))->assertOk();

    $admin->forceFill(['is_platform_admin' => false])->save();

    $this->actingAs($admin->fresh(), 'admin')->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});

it('does not connect on admin with a remember_web cookie or a back-office session replayed', function (): void {
    $admin = consolePlatformAdmin();
    $admin->forceFill(['remember_token' => 'remember-token-value'])->save();

    $recaller = Auth::guard('web')->getRecallerName();

    $this->withUnencryptedCookie($recaller, "{$admin->id}|remember-token-value|{$admin->password}")
        ->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));

    // Le même cookie sous le nom de rappel du garde `admin` n'ouvre rien non plus : ce garde n'a pas de « se souvenir de moi ».
    $this->withUnencryptedCookie(Auth::guard('admin')->getRecallerName(), "{$admin->id}|remember-token-value|{$admin->password}")
        ->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});

it('never issues a remember me cookie on admin, even when asked', function (): void {
    $admin = consolePlatformAdmin();
    $secret = ConsoleTotp::enrol($admin);
    $token = $admin->remember_token;

    $this->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9', 'remember' => '1']);
    $response = $this->post(consoleUrl('/two-factor'), ['code' => ConsoleTotp::code($secret), 'remember' => '1']);

    $names = array_map(fn ($cookie) => $cookie->getName(), $response->baseResponse->headers->getCookies());

    expect(array_filter($names, fn (string $name): bool => str_starts_with($name, 'remember_')))->toBe([])
        ->and($admin->fresh()->remember_token)->toBe($token);
});

it('regenerates the session on sign in and ends it on sign out', function (): void {
    $admin = consolePlatformAdmin();
    $secret = ConsoleTotp::enrol($admin);

    $this->get(consoleUrl('/login'));
    $before = session()->getId();

    $this->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9']);
    $afterPassword = session()->getId();
    expect($afterPassword)->not->toBe($before);

    $this->post(consoleUrl('/two-factor'), ['code' => ConsoleTotp::code($secret)]);
    expect(session()->getId())->not->toBe($afterPassword);

    $this->post(consoleUrl('/logout'))->assertRedirect(consoleUrl('/login'));
    $this->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});

it('does not expose the web sign in routes, nor the console, on the back-office host', function (): void {
    $this->get('https://'.config('hosts.app').'/login')->assertOk();
    $this->get('https://'.config('hosts.app').'/admin')->assertNotFound();
    $this->post(consoleUrl('/register'))->assertNotFound();
});

it('runs the account lookup and password check inside a 200 ms Timebox (A2)', function (): void {
    $calls = [];
    app()->bind(Timebox::class, function () use (&$calls): Timebox {
        return new class($calls) extends Timebox
        {
            /** @param array<int, int> $calls */
            public function __construct(private array &$calls) {}

            public function call(callable $callback, int $microseconds): mixed
            {
                $this->calls[] = $microseconds;

                return $callback($this);
            }
        };
    });

    $admin = consolePlatformAdmin();
    test()->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'wrong-password-123']);
    test()->post(consoleUrl('/login'), ['email' => 'nobody@example.test', 'password' => 'wrong-password-123']);

    expect($calls)->toBe([200_000, 200_000]);
});

it('throttles admin sign in attempts', function (): void {
    $admin = consolePlatformAdmin();

    foreach (range(1, 5) as $_) {
        $this->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'wrong-password-123'])->assertSessionHasErrors('email');
    }

    $this->post(consoleUrl('/login'), ['email' => $admin->email, 'password' => 'correct-horse-battery-9'])->assertTooManyRequests();
    RateLimiter::clear('admin-login|'.mb_strtolower($admin->email).'|127.0.0.1');
});

it('marks admin pages as never cacheable', function (): void {
    $this->get(consoleUrl('/login'))->assertHeader('Cache-Control', 'no-store, private');
});

it('refuses a platform admin without membership on /w/{wedding} of the back-office (S11)', function (): void {
    $ab = TenantAB::fresh();
    $admin = consolePlatformAdmin();

    foreach (['alpha', 'bravo'] as $slug) {
        $this->actingAs($admin, 'web')->get('https://'.config('hosts.app').'/w/'.$slug)->assertNotFound();
    }

    $ab->attackOverHttp(fn () => $this->actingAs($admin, 'web')->get('https://'.config('hosts.app').'/w/bravo'), 404);
});

it('keeps a member of a wedding out of the console', function (): void {
    $ab = TenantAB::fresh();
    $user = $ab->inA(fn () => Membership::factory()->create(['preset' => MembershipPreset::Couple])->user);

    $this->actingAs($user, 'web')->get(consoleUrl('/'))->assertRedirect(consoleUrl('/login'));
});
