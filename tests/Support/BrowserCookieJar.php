<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Pot à cookies d'un navigateur, selon RFC 6265 / 6265bis, pour vérifier l'isolation entre hôtes sans navigateur.
 *
 * Règles reproduites : cookie « host-only » quand `Domain` est absent, correspondance de domaine et de chemin,
 * `Secure` refusé hors HTTPS, préfixes `__Secure-` et `__Host-`, suppression par expiration.
 * Volontairement absents : la Public Suffix List et SameSite (navigation de premier niveau, sans effet ici).
 * Le test qui s'en sert fournit donc la preuve de ce que le SERVEUR émet, pas du navigateur ; la vérification
 * dans un vrai navigateur (curl sur la pile Docker) est `scripts/check-cookie-isolation.sh`.
 */
final class BrowserCookieJar
{
    /** @var array<string, array{name: string, value: string, host: string, hostOnly: bool, path: string, secure: bool}> */
    private array $cookies = [];

    /** @var list<string> Cookies refusés, au format « nom (hôte) : raison ». */
    private array $rejected = [];

    /**
     * Enregistre les en-têtes `Set-Cookie` reçus en réponse à une requête sur $url (texte brut, comme le navigateur).
     *
     * @param  list<string>  $setCookieHeaders
     */
    public function store(string $url, array $setCookieHeaders): void
    {
        $host = $this->host($url);
        $isHttps = parse_url($url, PHP_URL_SCHEME) === 'https';

        foreach ($setCookieHeaders as $header) {
            $parts = array_map('trim', explode(';', $header));
            [$name, $value] = array_pad(explode('=', (string) array_shift($parts), 2), 2, '');
            $attributes = [];

            foreach ($parts as $part) {
                [$key, $attributeValue] = array_pad(explode('=', $part, 2), 2, '');
                $attributes[strtolower($key)] = $attributeValue;
            }

            $domain = isset($attributes['domain']) ? strtolower(ltrim($attributes['domain'], '.')) : null;
            $secure = array_key_exists('secure', $attributes);
            $path = $attributes['path'] ?? '/';

            if ($domain !== null && ! $this->domainMatches($host, $domain)) {
                $this->reject($name, $host, 'Domain ne correspond pas à l\'hôte');

                continue;
            }

            if ($secure && ! $isHttps) {
                $this->reject($name, $host, 'Secure reçu hors HTTPS');

                continue;
            }

            if (str_starts_with(strtolower($name), '__secure-') && ! $secure) {
                $this->reject($name, $host, '__Secure- sans Secure');

                continue;
            }

            if (str_starts_with(strtolower($name), '__host-') && (! $secure || $domain !== null || $path !== '/')) {
                $this->reject($name, $host, '__Host- exige Secure, Path=/ et pas de Domain');

                continue;
            }

            $storedHost = $domain ?? $host;
            $key = "{$name}|{$storedHost}|".($domain === null ? 'host' : 'domain')."|{$path}";

            if ($this->isExpired($attributes)) {
                unset($this->cookies[$key]);

                continue;
            }

            $this->cookies[$key] = [
                'name' => $name,
                'value' => $value,
                'host' => $storedHost,
                'hostOnly' => $domain === null,
                'path' => $path,
                'secure' => $secure,
            ];
        }
    }

    /**
     * Cookies que le navigateur enverrait à $url.
     *
     * @return array<string, string> nom => valeur
     */
    public function cookiesFor(string $url): array
    {
        $host = $this->host($url);
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $isHttps = parse_url($url, PHP_URL_SCHEME) === 'https';
        $sent = [];

        foreach ($this->cookies as $cookie) {
            $matchesHost = $cookie['hostOnly']
                ? $cookie['host'] === $host
                : $this->domainMatches($host, $cookie['host']);

            if ($matchesHost
                && ($isHttps || ! $cookie['secure'])
                && $this->pathMatches($path, $cookie['path'])) {
                $sent[$cookie['name']] = $cookie['value'];
            }
        }

        return $sent;
    }

    /**
     * @return list<string>
     */
    public function rejected(): array
    {
        return $this->rejected;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function isExpired(array $attributes): bool
    {
        if (isset($attributes['max-age'])) {
            return (int) $attributes['max-age'] <= 0;
        }

        return isset($attributes['expires']) && strtotime($attributes['expires']) !== false && strtotime($attributes['expires']) < time();
    }

    private function host(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    private function domainMatches(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }

    private function pathMatches(string $requestPath, string $cookiePath): bool
    {
        return $requestPath === $cookiePath
            || $cookiePath === '/'
            || str_starts_with($requestPath, rtrim($cookiePath, '/').'/');
    }

    private function reject(string $name, string $host, string $reason): void
    {
        $this->rejected[] = "{$name} ({$host}) : {$reason}";
    }
}
