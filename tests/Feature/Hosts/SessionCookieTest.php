<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

/*
 * Attributs des cookies de session et XSRF, sur chacun des trois groupes d'hôtes (ADR 003, S3) :
 * `__Host-`, Secure, HttpOnly, SameSite=Lax, Path=/, jamais de Domain.
 * Ces tests tournent en HTTP simple côté Laravel (aucun navigateur) : l'attribut Secure est donc posé par la
 * configuration et non déduit de la requête ; on le vérifie aussi sur une requête HTTP, pour le prouver.
 */

beforeEach(function (): void {
    // Un slug inconnu répond 404 sans session (28c) : le site invité sondé doit exister et être publié.
    Wedding::factory()->published()->create(['slug' => 'demo']);
});

/**
 * URL d'une page du groupe d'hôtes demandé (appelé dans le test : la configuration n'existe pas avant).
 */
function groupSessionCookie(string $group): string
{
    return match ($group) {
        'back-office' => '__Host-app-session',
        'admin' => '__Host-admin-session',
        default => '__Host-guest-session',
    };
}

function groupUrl(string $group, string $scheme = 'https'): string
{
    return match ($group) {
        'back-office' => "{$scheme}://".config('hosts.app').'/login',
        'admin' => "{$scheme}://".config('hosts.admin').'/login',
        default => "{$scheme}://demo.".config('hosts.guest_domain').'/',
    };
}

/**
 * @return array<string, Cookie>
 */
function cookiesOf(TestResponse $response): array
{
    $cookies = [];

    foreach ($response->baseResponse->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie;
    }

    return $cookies;
}

it('has the session cookie settings hard-wired in the configuration', function (): void {
    expect(config('session.cookie'))->toStartWith('__Host-')
        ->and(config('session.cookies'))->toBe([
            'app' => '__Host-app-session',
            'admin' => '__Host-admin-session',
            'guest' => '__Host-guest-session',
        ])
        ->and(config('session.domain'))->toBeNull()
        ->and(config('session.path'))->toBe('/')
        ->and(config('session.secure'))->toBeTrue()
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        ->and(config('session.partitioned'))->toBeFalse();
});

it('does not let the environment weaken the session cookie', function (): void {
    // Anciennes variables encore présentes dans un .env existant : sans effet.
    foreach (['SESSION_DOMAIN' => '.mariage.localhost', 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_COOKIE' => 'laravel_session', 'SESSION_SAME_SITE' => 'none', 'SESSION_HTTP_ONLY' => 'false', 'SESSION_PATH' => '/app'] as $name => $value) {
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv("{$name}={$value}");
    }

    try {
        $config = require config_path('session.php');
    } finally {
        foreach (['SESSION_DOMAIN', 'SESSION_SECURE_COOKIE', 'SESSION_COOKIE', 'SESSION_SAME_SITE', 'SESSION_HTTP_ONLY', 'SESSION_PATH'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
    }

    expect($config['cookie'])->toStartWith('__Host-')
        ->and($config['cookies'])->each->toStartWith('__Host-')
        ->and($config['domain'])->toBeNull()
        ->and($config['secure'])->toBeTrue()
        ->and($config['same_site'])->toBe('lax')
        ->and($config['http_only'])->toBeTrue()
        ->and($config['path'])->toBe('/');
});

it('sets a __Host- session cookie on every host group', function (string $group): void {
    $cookies = cookiesOf($this->get(groupUrl($group)));
    $session = $cookies[groupSessionCookie($group)] ?? null;

    expect($session)->toBeInstanceOf(Cookie::class)
        ->and($session->getName())->toStartWith('__Host-')
        ->and($session->isSecure())->toBeTrue()
        ->and($session->isHttpOnly())->toBeTrue()
        ->and($session->getSameSite())->toBe('lax')
        ->and($session->getPath())->toBe('/')
        ->and($session->getDomain())->toBeNull();
})->with(['back-office', 'admin', 'guest site']);

it('sets the XSRF cookie host-only, Secure and SameSite=Lax on every host group', function (string $group): void {
    $xsrf = cookiesOf($this->get(groupUrl($group)))['XSRF-TOKEN'] ?? null;

    // Nom fixé par Laravel et lu par le client HTTP d'Inertia : pas de préfixe `__Host-` possible sans
    // surcharger les deux. Il ne contient que le jeton CSRF, lié à la session ; host-only, donc isolé par hôte.
    expect($xsrf)->toBeInstanceOf(Cookie::class)
        ->and($xsrf->isSecure())->toBeTrue()
        ->and($xsrf->isHttpOnly())->toBeFalse()
        ->and($xsrf->getSameSite())->toBe('lax')
        ->and($xsrf->getPath())->toBe('/')
        ->and($xsrf->getDomain())->toBeNull();
})->with(['back-office', 'admin', 'guest site']);

it('never emits a Domain attribute in a Set-Cookie header', function (string $group): void {
    $headers = $this->get(groupUrl($group))->baseResponse->headers->all('set-cookie');

    expect($headers)->not->toBeEmpty();

    foreach ($headers as $header) {
        expect(strtolower($header))->not->toContain('domain=')
            ->and(strtolower($header))->toContain('secure')
            ->and(strtolower($header))->toContain('samesite=lax');
    }
})->with(['back-office', 'admin', 'guest site']);

it('keeps Secure even when the request arrives over plain HTTP', function (): void {
    // Local sans TLS (tests, `php artisan serve`) : l'attribut vient de la configuration, pas du schéma de la requête.
    $session = cookiesOf($this->get('http://'.config('hosts.app').'/login'))['__Host-app-session'];

    expect($session->isSecure())->toBeTrue();
});
