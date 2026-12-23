<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\Octane\OctaneServer;

/*
 * Limite de taille du corps (tâche 69, m464) sur le VRAI serveur : le test importe le fichier de prod
 * `docker/caddy/request-body-limit.caddy` dans le Caddyfile de test, démarre FrankenPHP et envoie des corps de part
 * et d'autre des limites (2 MiB par défaut, 8 MiB pour l'import d'invités). Un test unitaire de PHP ne prouverait rien :
 * la limite vit dans Caddy, avant PHP. Sauté sans binaire `frankenphp` ; échoue si `FRANKENPHP_REQUIRED=true`.
 * "Juste en dessous" = pas de 413 (la route de test répond 404/405 : seul compte que Caddy laisse passer le corps).
 */

function bodyServer(): OctaneServer
{
    static $server = null;

    if ($server instanceof OctaneServer) {
        return $server;
    }

    $server = OctaneServer::prepare();
    register_shutdown_function(fn () => $server->stop());
    touch($server->databasePath());

    try {
        $server->start();
    } catch (Throwable $e) {
        $server->stop();
        $server = null;

        throw $e;
    }

    return $server;
}

function postBody(string $path, int $bytes, bool $chunked = false, string $contentType = 'application/json'): ResponseInterface
{
    $body = Utils::streamFor(str_repeat('a', $bytes));

    if ($chunked) {
        // Sans Content-Length (Transfer-Encoding: chunked) : la limite doit tenir aussi quand la taille n'est pas annoncée.
        $body = new PumpStream(function (int $length) use (&$bytes): string|false {
            $chunk = min($length, $bytes);
            $bytes -= $chunk;

            return $chunk === 0 ? false : str_repeat('a', $chunk);
        });
    }

    return (new Client(['http_errors' => false, 'allow_redirects' => false, 'timeout' => 30]))->post(
        'http://127.0.0.1:'.bodyServer()->port.$path,
        ['headers' => ['Host' => config('hosts.app'), 'Content-Type' => $contentType], 'body' => $body],
    );
}

const MIB = 1_048_576;
const IMPORT_PATH = '/w/demo/guests/import';

it('refuses with 413 a body above 2 MiB on any URL, before PHP', function (): void {
    expect(postBody('/login', 2 * MIB + 1)->getStatusCode())->toBe(413)
        ->and(postBody('/w/demo/site/pages/accueil', 3 * MIB)->getStatusCode())->toBe(413)
        ->and(postBody('/inexistant', 20 * MIB)->getStatusCode())->toBe(413);
});

it('lets through a body just under 2 MiB', function (): void {
    expect(postBody('/login', 2 * MIB)->getStatusCode())->not->toBe(413)
        ->and(postBody('/login', 2 * MIB - 1)->getStatusCode())->not->toBe(413);
});

it('applies the limit to a body sent without Content-Length', function (): void {
    expect(postBody('/login', 3 * MIB, chunked: true)->getStatusCode())->toBe(413)
        ->and(postBody('/login', MIB, chunked: true)->getStatusCode())->not->toBe(413);
});

it('allows up to 8 MiB on the guest import route only, for multipart only', function (): void {
    $multipart = 'multipart/form-data; boundary=abc123';

    expect(postBody(IMPORT_PATH, 5 * MIB, contentType: $multipart)->getStatusCode())->not->toBe(413)
        ->and(postBody(IMPORT_PATH, 8 * MIB, contentType: $multipart)->getStatusCode())->not->toBe(413)
        ->and(postBody(IMPORT_PATH, 8 * MIB + 1, contentType: $multipart)->getStatusCode())->toBe(413)
        // Pas d'exception par préfixe : la même taille ailleurs, y compris sous /w/demo/guests, reste refusée.
        ->and(postBody('/w/demo/guests/import/x/y', 5 * MIB, contentType: $multipart)->getStatusCode())->toBe(413)
        ->and(postBody('/w/demo/guests', 5 * MIB, contentType: $multipart)->getStatusCode())->toBe(413);
});

it('keeps JSON on the import route at 2 MiB (decoded by TrimStrings before auth)', function (): void {
    expect(postBody(IMPORT_PATH, 5 * MIB)->getStatusCode())->toBe(413)
        ->and(postBody(IMPORT_PATH, 5 * MIB, contentType: 'application/json; charset=utf-8')->getStatusCode())->toBe(413)
        ->and(postBody(IMPORT_PATH, 5 * MIB, contentType: 'text/plain')->getStatusCode())->toBe(413)
        ->and(postBody(IMPORT_PATH, 2 * MIB, contentType: 'application/json')->getStatusCode())->not->toBe(413);
});

it('does not let a multipart Content-Type containing "json" pass for the 8 MiB exception', function (): void {
    // Laravel isJson() matche /json ou +json n'importe où dans l'en-tête : ce corps serait décodé comme du JSON.
    expect(postBody(IMPORT_PATH, 5 * MIB, contentType: 'multipart/form-data; boundary=/json')->getStatusCode())->toBe(413)
        ->and(postBody(IMPORT_PATH, 5 * MIB, contentType: 'multipart/form-data; boundary=x+JSON')->getStatusCode())->toBe(413);
});

it('gives a real multipart body on the import route its 8 MiB', function (): void {
    expect(postBody(IMPORT_PATH, 5 * MIB, contentType: 'Multipart/Form-Data; boundary=----WebKitFormBoundaryabc')->getStatusCode())->not->toBe(413);
});
