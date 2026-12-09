<?php

declare(strict_types=1);

namespace App\Support\Hosts;

use RuntimeException;

/**
 * Adresse absolue d'un chemin du site du mariage, `<schéma>://<slug>.<domaine invités>[:port]<chemin>` (ADR 003). Le domaine
 * vient de `config/hosts.php`, jamais en dur ; schéma et port sont ceux de `APP_URL` (même entrée HTTPS pour les trois hôtes,
 * y compris le port local 8443). Sans domaine invités configuré, le site n'existe pas : exception.
 */
final class GuestSiteUrl
{
    public static function for(string $slug, string $path): string
    {
        $domain = config('hosts.guest_domain');

        if (! is_string($domain) || $domain === '') {
            throw new RuntimeException('The guest domain is not configured (GUEST_DOMAIN).');
        }

        $parts = parse_url(config()->string('app.url'));
        $scheme = ($parts['scheme'] ?? 'https') === 'http' ? 'http' : 'https';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$slug.'.'.$domain.$port.'/'.ltrim($path, '/');
    }
}
