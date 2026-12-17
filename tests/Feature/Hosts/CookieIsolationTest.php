<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\BrowserCookieJar;

/*
 * Isolation des cookies entre hôtes (ADR 003, S3, S4) : un cookie posé sur le back-office n'est envoyé ni à
 * l'admin ni à un site invité, et deux sites invités ne partagent rien.
 *
 * Un « navigateur » (BrowserCookieJar, règles RFC 6265bis) rejoue les Set-Cookie RÉELS de l'application sur les
 * vrais noms d'hôtes de la configuration. Complété, sur la pile Docker, par scripts/check-cookie-isolation.sh.
 */

beforeEach(function (): void {
    // Un slug inconnu répond 404 sans session (28c) : les deux sites invités sondés existent et sont publiés.
    Wedding::factory()->published()->create(['slug' => 'demo']);
    Wedding::factory()->published()->create(['slug' => 'autre']);
});

/**
 * Une navigation : envoie à $url les cookies que le navigateur enverrait, range ceux reçus en réponse.
 */
function browse(BrowserCookieJar $jar, string $url): TestResponse
{
    $test = test();
    $response = $test->call('GET', $url, [], $jar->cookiesFor($url));
    $jar->store($url, $response->baseResponse->headers->all('set-cookie'));

    // Comme Octane entre deux requêtes d'un même worker.
    $driver = app('session')->driver();
    $driver->flush();
    $driver->regenerate();

    return $response;
}

function firstCookie(TestResponse $response): Cookie
{
    return $response->baseResponse->headers->getCookies()[0];
}

function jarHosts(): array
{
    return [
        'app' => 'https://'.config('hosts.app').'/login',
        'admin' => 'https://'.config('hosts.admin').'/login',
        'demo' => 'https://demo.'.config('hosts.guest_domain').'/',
        'other' => 'https://autre.'.config('hosts.guest_domain').'/',
    ];
}

it('sends nothing from the back-office to the admin host or to guest sites, and the reverse', function (): void {
    $jar = new BrowserCookieJar;
    $urls = jarHosts();
    $names = ['app' => '__Host-app-session', 'admin' => '__Host-admin-session', 'demo' => '__Host-guest-session', 'other' => '__Host-guest-session'];

    foreach ($urls as $url) {
        browse($jar, $url);
    }

    expect($jar->rejected())->toBe([]);

    $sentTo = array_map(fn (string $url) => $jar->cookiesFor($url), $urls);

    // Chaque hôte reçoit exactement ses propres cookies : un de session (nom propre à son groupe) et un XSRF,
    // et aucune valeur n'est commune à deux hôtes.
    foreach ($sentTo as $host => $cookies) {
        expect(array_keys($cookies))->toEqualCanonicalizing([$names[$host], 'XSRF-TOKEN'], "cookies de {$host}");
    }

    $values = array_map(fn (array $cookies, string $host) => $cookies[$names[$host]], $sentTo, array_keys($sentTo));
    $tokens = array_map(fn (array $cookies) => $cookies['XSRF-TOKEN'], $sentTo);

    expect(array_unique($values))->toHaveCount(4)
        ->and(array_unique($tokens))->toHaveCount(4);
});

it('returns a fresh session on each host instead of the one of another host', function (): void {
    $jar = new BrowserCookieJar;
    $urls = jarHosts();

    $appCookie = firstCookie(browse($jar, $urls['app']));

    // Même navigateur, autre hôte : la requête n'emporte aucun cookie de session de l'app, la réponse en émet un nouveau.
    foreach (['admin', 'demo', 'other'] as $other) {
        expect($jar->cookiesFor($urls[$other]))->not->toHaveKey($appCookie->getName());

        $received = firstCookie(browse($jar, $urls[$other]));

        expect($received->getValue())->not->toBe($appCookie->getValue());
    }
});

it('refuses a __Host- cookie that tries to be shared through Domain', function (): void {
    // Un site invité (ex. contenu d'éditeur piégé) ne peut pas poser un cookie de session pour tout le domaine
    // invités, ni écraser celui d'un autre site : le préfixe __Host- l'interdit.
    $jar = new BrowserCookieJar;
    $guestDomain = (string) config('hosts.guest_domain');
    $hostile = '__Host-guest-session'."=fixation; path=/; domain={$guestDomain}; secure; httponly; samesite=lax";

    $jar->store('https://demo.'.$guestDomain.'/', [$hostile]);

    expect($jar->rejected())->toHaveCount(1)
        ->and($jar->cookiesFor('https://autre.'.$guestDomain.'/'))->toBe([]);
});

it('would leak across sites with a Domain cookie, which proves the jar models domain sharing', function (): void {
    // Témoin négatif : sans __Host-, un cookie avec Domain serait bien partagé entre sous-domaines.
    $jar = new BrowserCookieJar;
    $guestDomain = (string) config('hosts.guest_domain');
    $shared = "session=abc; path=/; domain={$guestDomain}; secure; httponly; samesite=lax";

    $jar->store('https://demo.'.$guestDomain.'/', [$shared]);

    expect($jar->cookiesFor('https://autre.'.$guestDomain.'/'))->toBe(['session' => 'abc'])
        ->and($jar->cookiesFor('https://'.config('hosts.app').'/'))->toBe([]);
});

it('keeps the guest domain outside the back-office domain', function (): void {
    // Le domaine invités n'est pas un sous-domaine du back-office : aucun cookie à Domain ne peut les relier.
    expect((string) config('hosts.guest_domain'))->not->toEndWith('.'.config('hosts.app'))
        ->and((string) config('hosts.app'))->not->toEndWith('.'.config('hosts.guest_domain'));
});
