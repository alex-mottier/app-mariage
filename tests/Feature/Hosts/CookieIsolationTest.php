<?php

declare(strict_types=1);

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

/**
 * Une navigation : envoie à $url les cookies que le navigateur enverrait, range ceux reçus en réponse.
 */
function browse(BrowserCookieJar $jar, string $url): TestResponse
{
    $test = test();
    $response = $test->call('GET', $url, [], $jar->cookiesFor($url));
    $jar->store($url, $response->baseResponse->headers->all('set-cookie'));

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
        'admin' => 'https://'.config('hosts.admin').'/',
        'demo' => 'https://demo.'.config('hosts.guest_domain').'/',
        'other' => 'https://autre.'.config('hosts.guest_domain').'/',
    ];
}

it('sends nothing from the back-office to the admin host or to guest sites, and the reverse', function (): void {
    $jar = new BrowserCookieJar;
    $urls = jarHosts();

    foreach ($urls as $url) {
        browse($jar, $url);
    }

    expect($jar->rejected())->toBe([]);

    $session = config('session.cookie');
    $sentTo = array_map(fn (string $url) => $jar->cookiesFor($url), $urls);

    // Chaque hôte reçoit exactement ses propres cookies : un de session et un XSRF, au contenu distinct.
    foreach ($sentTo as $host => $cookies) {
        expect($cookies)->toHaveKeys([$session, 'XSRF-TOKEN'], "cookies de {$host}");
    }

    $values = array_map(fn (array $cookies) => $cookies[$session], $sentTo);
    $tokens = array_map(fn (array $cookies) => $cookies['XSRF-TOKEN'], $sentTo);

    expect(array_unique($values))->toHaveCount(4)
        ->and(array_unique($tokens))->toHaveCount(4);
});

it('returns a fresh session on each host instead of the one of another host', function (): void {
    $jar = new BrowserCookieJar;
    $urls = jarHosts();

    $first = browse($jar, $urls['app']);
    $appCookie = firstCookie($first);

    // Même navigateur, autre hôte : la requête n'emporte aucun cookie de l'app, la réponse en émet de nouveaux.
    foreach (['admin', 'demo', 'other'] as $other) {
        expect($jar->cookiesFor($urls[$other]))->not->toHaveKey($appCookie->getName());

        $response = browse($jar, $urls[$other]);
        $received = firstCookie($response);

        expect($received->getName())->toBe($appCookie->getName())
            ->and($received->getValue())->not->toBe($appCookie->getValue());
    }
});

it('refuses a __Host- cookie that tries to be shared through Domain', function (): void {
    // Un site invité (ex. contenu d'éditeur piégé) ne peut pas poser un cookie de session pour tout le domaine
    // invités, ni écraser celui d'un autre site : le préfixe __Host- l'interdit.
    $jar = new BrowserCookieJar;
    $guestDomain = (string) config('hosts.guest_domain');
    $hostile = config('session.cookie')."=fixation; path=/; domain={$guestDomain}; secure; httponly; samesite=lax";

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

it('does not share the back-office session with the guest domain even for a shared parent', function (): void {
    // Le domaine invités n'est pas un sous-domaine du back-office : aucun cookie à Domain ne peut les relier.
    expect((string) config('hosts.guest_domain'))->not->toEndWith('.'.config('hosts.app'))
        ->and((string) config('hosts.app'))->not->toEndWith('.'.config('hosts.guest_domain'));
});
