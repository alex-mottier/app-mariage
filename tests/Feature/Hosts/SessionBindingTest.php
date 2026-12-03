<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/*
 * Session liée à l'hôte (ADR 003, S3, A1). Le rejeu d'un cookie de session d'un hôte vers un autre ne doit jamais
 * donner accès à la même session, qu'il vienne d'un navigateur honnête (cookie non envoyé) ou d'un attaquant qui
 * recopie lui-même la valeur (même nom de cookie entre deux sites invités ; nom recopié entre deux groupes).
 */

beforeEach(function (): void {
    // Sondes de test : écrire / lire une valeur dans la session de l'hôte courant, sur les trois groupes.
    $set = fn () => response(session()->getId().'|set:'.tap('secret-'.uniqid(), fn ($v) => session(['secret' => $v])));
    $get = fn () => response(session()->getId().'|'.session('secret', 'none'));

    foreach ([config('hosts.app'), config('hosts.admin'), '{slug}.'.config('hosts.guest_domain')] as $domain) {
        Route::middleware('web')->domain($domain)->group(function () use ($set, $get): void {
            Route::get('/__probe/set', $set);
            Route::get('/__probe/get', $get);
        });
    }
});

function probe(string $url, array $cookies = []): TestResponse
{
    $response = test()->call('GET', $url, [], $cookies);

    // Ce que fait Octane entre deux requêtes d'un même worker (Laravel\Octane\Listeners\FlushSessionState).
    $driver = app('session')->driver();
    $driver->flush();
    $driver->regenerate();

    return $response;
}

function sessionCookieOf(TestResponse $response, string $name): string
{
    foreach ($response->baseResponse->headers->getCookies() as $cookie) {
        if ($cookie->getName() === $name) {
            return (string) $cookie->getValue();
        }
    }

    throw new RuntimeException("Cookie {$name} absent de la réponse.");
}

/** @return array{0: string, 1: string} identifiant de session, secret lu */
function sessionState(TestResponse $response): array
{
    return explode('|', $response->getContent());
}

it('names the session cookie after the host group, on each request', function (): void {
    $app = 'https://'.config('hosts.app');
    $admin = 'https://'.config('hosts.admin');
    $guest = 'https://demo.'.config('hosts.guest_domain');

    // Quatre requêtes enchaînées dans le même processus (comme un worker Octane) : le nom suit l'hôte de chaque requête.
    foreach ([[$app, '__Host-app-session'], [$admin, '__Host-admin-session'], [$guest, '__Host-guest-session'], [$app, '__Host-app-session']] as [$base, $name]) {
        $names = array_map(fn ($c) => $c->getName(), probe("{$base}/__probe/get")->baseResponse->headers->getCookies());

        expect($names)->toContain($name);

        foreach (['__Host-app-session', '__Host-admin-session', '__Host-guest-session'] as $other) {
            if ($other !== $name) {
                expect($names)->not->toContain($other);
            }
        }
    }
});

it('keeps a session working on its own host across requests mixed with other hosts', function (): void {
    $app = 'https://'.config('hosts.app');
    $admin = 'https://'.config('hosts.admin');

    $first = probe("{$app}/__probe/set");
    $cookie = ['__Host-app-session' => sessionCookieOf($first, '__Host-app-session')];

    probe("{$admin}/__probe/set");   // une requête sur un autre groupe entre-temps

    expect(sessionState(probe("{$app}/__probe/get", $cookie))[1])->toStartWith('secret-');
});

it('does not give access to the session of demo.invites when its cookie is replayed on autre.invites', function (): void {
    $guestDomain = config('hosts.guest_domain');
    $demo = "https://demo.{$guestDomain}/__probe";
    $name = '__Host-guest-session';

    $set = probe("{$demo}/set");
    $stolen = [$name => sessionCookieOf($set, $name)];
    [$demoId] = sessionState($set);

    // Même nom de cookie, même valeur chiffrée valide, autre site invité : session rejetée et régénérée.
    $replay = probe("https://autre.{$guestDomain}/__probe/get", $stolen);
    [$replayId, $secret] = sessionState($replay);

    expect($secret)->toBe('none')
        ->and($replayId)->not->toBe($demoId);

    // La session d'origine reste intacte sur son propre hôte : le rejeu ne l'a pas détruite.
    expect(sessionState(probe("{$demo}/get", $stolen))[1])->toStartWith('secret-');
});

it('does not give access to a session replayed from app to admin, from a guest site to app, or the reverse', function (string $from, string $to): void {
    $hosts = [
        'app' => 'https://'.config('hosts.app'),
        'admin' => 'https://'.config('hosts.admin'),
        'guest' => 'https://demo.'.config('hosts.guest_domain'),
    ];
    $names = ['app' => '__Host-app-session', 'admin' => '__Host-admin-session', 'guest' => '__Host-guest-session'];

    $set = probe("{$hosts[$from]}/__probe/set");
    $value = sessionCookieOf($set, $names[$from]);
    [$fromId] = sessionState($set);

    // 1) cookie envoyé tel quel à l'autre groupe (un navigateur ne le ferait pas ; curl ou un proxy si) ;
    // 2) valeur recopiée sous le nom de cookie du groupe visé (attaquant) : rejetée, le nom est lié à la valeur chiffrée.
    foreach ([[$names[$from] => $value], [$names[$to] => $value]] as $cookies) {
        [$id, $secret] = sessionState(probe("{$hosts[$to]}/__probe/get", $cookies));

        expect($secret)->toBe('none')
            ->and($id)->not->toBe($fromId);
    }
})->with([
    'app to admin' => ['app', 'admin'],
    'admin to app' => ['admin', 'app'],
    'guest site to app' => ['guest', 'app'],
    'app to guest site' => ['app', 'guest'],
    'guest site to admin' => ['guest', 'admin'],
]);

it('stores the exact host in the session', function (): void {
    $host = strtolower('demo.'.config('hosts.guest_domain'));

    $set = test()->call('GET', "https://{$host}/__probe/set");

    expect(session('_bound_host'))->toBe($host)
        ->and($set->getContent())->toContain('set:');
});
