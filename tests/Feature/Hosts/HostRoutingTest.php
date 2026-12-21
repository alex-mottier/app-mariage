<?php

declare(strict_types=1);

pest()->group('front');

use App\Domains\Core\Internal\Wedding;
use App\Models\User;
use App\Support\Hosts\Slug;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Tests\Support\Admin\ConsoleTotp;

/*
 * Trois groupes de routes, un par hôte (ADR 003) : back-office, admin, sites invités `{slug}`.
 * Les hôtes viennent de la configuration (config/hosts.php), jamais de noms écrits en dur.
 */

function backOfficeUrl(string $path = '/'): string
{
    return 'https://'.config('hosts.app').$path;
}

function adminUrl(string $path = '/'): string
{
    return 'https://'.config('hosts.admin').$path;
}

function guestUrl(string $slug, string $path = '/'): string
{
    return "https://{$slug}.".config('hosts.guest_domain').$path;
}

it('reads the three hosts from the environment', function (): void {
    expect(config('hosts.app'))->toBeString()->not->toBeEmpty()
        ->and(config('hosts.admin'))->toBeString()->not->toBeEmpty()
        ->and(config('hosts.guest_domain'))->toBeString()->not->toBeEmpty()
        ->and(config('hosts.guest_domain'))->not->toEndWith((string) config('hosts.app'))
        ->and(config('hosts.app'))->not->toEndWith((string) config('hosts.guest_domain'));
});

it('serves the back-office only on its own host', function (): void {
    $this->get(backOfficeUrl('/'))->assertOk();
    $this->get(backOfficeUrl('/login'))->assertOk();
});

it('serves the Passkeys routes under the back-office host only', function (): void {
    // Les routes du paquet sont déplacées par AppServiceProvider + routes/web.php : si une mise à jour du paquet
    // change son fichier de routes, ce test casse au lieu de laisser les routes disparaître ou fuir.
    foreach (['passkey.login-options', 'passkey.login', 'passkey.registration-options', 'passkey.store', 'passkey.confirm', 'well-known.passkeys'] as $name) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull("route {$name}")
            ->and($route->getDomain())->toBe(config('hosts.app'));
    }

    $this->get(backOfficeUrl('/passkeys/login/options'))->assertOk();
    $this->get(adminUrl('/passkeys/login/options'))->assertNotFound();
    $this->get(guestUrl('demo', '/passkeys/login/options'))->assertNotFound();
});

it('serves the admin home only on the admin host, to a signed in platform admin', function (): void {
    $this->get(adminUrl('/'))->assertRedirect(adminUrl('/login'));

    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();

    ConsoleTotp::enrol($admin);

    $this->actingAs($admin, 'admin')->withSession(ConsoleTotp::verifiedSession($admin))->get(adminUrl('/'))->assertOk()->assertInertia(fn ($page) => $page->component('home', false));
});

it('serves a guest site on the slug of an existing wedding and binds the slug', function (): void {
    Wedding::factory()->published()->create(['slug' => 'demo', 'partner_one' => 'Demo']);
    Wedding::factory()->published()->create(['slug' => 'marie-et-paul-2027', 'partner_one' => 'Marie']);

    $this->get(guestUrl('demo'))->assertOk()->assertInertia(fn ($page) => $page->component('home', false)->where('wedding.partnerOne', 'Demo'));
    $this->get(guestUrl('marie-et-paul-2027'))->assertOk()->assertInertia(fn ($page) => $page->where('wedding.partnerOne', 'Marie'));
});

it('does not serve back-office or authentication routes on the admin host or on guest sites', function (string $path): void {
    // `/login` existe sur l'hôte admin (connexion de la console, tâche 22a), mais pas celle du back-office : voir AdminGuardTest.
    if ($path !== '/login') {
        $this->get(adminUrl($path))->assertNotFound();
    }

    $this->get(guestUrl('demo', $path))->assertNotFound();
})->with([
    '/login',
    '/register',
    '/forgot-password',
    '/dashboard',
    '/settings/profile',
    '/passkeys/login/options',
    '/two-factor-challenge',
]);

it('does not serve admin or guest pages on the other hosts', function (): void {
    // « / » existe sur les trois hôtes : chaque hôte répond sa propre page, jamais celle d'un autre groupe.
    $this->get(backOfficeUrl('/'))->assertInertia(fn ($page) => $page->component('welcome')->missing('wedding'));
    $this->get(adminUrl('/login'))->assertInertia(fn ($page) => $page->component('login', false)->missing('wedding'));

    Wedding::factory()->published()->create(['slug' => 'demo', 'partner_one' => 'Demo']);
    $this->get(guestUrl('demo'))->assertInertia(fn ($page) => $page->where('wedding.partnerOne', 'Demo'));
});

it('refuses reserved and IDN-looking slugs on the guest domain', function (string $slug): void {
    $this->get(guestUrl($slug))->assertNotFound();
})->with(['www', 'app', 'admin', 'api', 'mail', 'staging', 'xn--mller-kva', 'ab--cd']);

it('still accepts ordinary slugs close to the reserved ones', function (string $slug): void {
    Wedding::factory()->published()->create(['slug' => $slug]);

    $this->get(guestUrl($slug))->assertOk();
})->with(['apple', 'admin-paul', 'my-app', 'a-b', 'paul-et-marie', 'x1']);

it('answers 404 for unknown hosts', function (string $url): void {
    $this->get($url)->assertNotFound();
})->with([
    'unrelated host' => fn () => 'https://example.test/',
    'back-office host used as a guest domain' => fn () => 'https://demo.'.config('hosts.app').'/',
    'bare guest domain' => fn () => 'https://'.config('hosts.guest_domain').'/',
    'two labels under the guest domain' => fn () => 'https://a.b.'.config('hosts.guest_domain').'/',
    'slug with a forbidden character' => fn () => 'https://de_mo.'.config('hosts.guest_domain').'/',
    'slug starting with a hyphen' => fn () => 'https://-demo.'.config('hosts.guest_domain').'/',
]);

it('keeps the health check reachable on any host', function (): void {
    $this->get(backOfficeUrl('/up'))->assertOk();
});

it('derives the back-office host from APP_URL when APP_HOST is empty and omits unconfigured groups', function (): void {
    $result = Process::path(base_path())
        ->env([
            'APP_URL' => 'https://app-mariage.test',
            'APP_HOST' => '',
            'ADMIN_HOST' => '',
            'GUEST_DOMAIN' => '',
        ])
        ->run([PHP_BINARY, 'artisan', 'tinker', '--execute', 'echo json_encode(config("hosts"));'])
        ->throw();

    $hosts = json_decode(trim($result->output()), true, flags: JSON_THROW_ON_ERROR);

    expect($hosts['app'])->toBe('app-mariage.test')
        ->and($hosts['admin'])->toBeNull()
        ->and($hosts['guest_domain'])->toBeNull();
});

it('centralises the slug rules for the route constraint and for wedding creation', function (): void {
    expect(config('hosts.slug_pattern'))->toBe(Slug::pattern())
        ->and(config('hosts.reserved_slugs'))->toBe(Slug::RESERVED)
        ->and(Slug::RESERVED)->toContain('mta-sts', 'autoconfig', 'autodiscover', 'www', 'staging');

    foreach (['www', 'mta-sts', 'autoconfig', 'autodiscover', 'xn--mller-kva', 'ab--cd', '-a', 'a-', 'A', 'a.b', '', str_repeat('a', 64)] as $invalid) {
        expect(Slug::isValid($invalid))->toBeFalse("slug « {$invalid} »");
    }

    foreach (['paul-et-marie', 'apple', 'admin-paul', 'x1', 'a', str_repeat('a', 63)] as $valid) {
        expect(Slug::isValid($valid))->toBeTrue("slug « {$valid} »");
    }

    foreach (['mta-sts', 'autoconfig', 'autodiscover'] as $reserved) {
        $this->get(guestUrl($reserved))->assertNotFound();
    }
});

it('protects no admin or guest route with the shared web guard (ADR 003)', function (): void {
    // Le garde `web` est commun aux hôtes et son cookie « se souvenir de moi » (`remember_web_*`) n'est lié à aucun hôte :
    // la console a donc son garde `admin` (tâche 22a, `platform.admin`, voir AdminGuardTest) et aucune route de `admin.` ni
    // d'un site du mariage n'utilise `auth` (garde `web`) ni `Authenticate`.
    $domains = [config('hosts.admin'), '{slug}.'.config('hosts.guest_domain')];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! in_array($route->getDomain(), $domains, true)) {
            continue;
        }

        $guards = collect($route->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || str_contains($m, 'Authenticate')));

        expect($guards->all())->toBe([], 'route '.$route->uri().' sur '.$route->getDomain());
    }
});
