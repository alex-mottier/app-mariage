<?php

declare(strict_types=1);

namespace App\Support\Hosts;

/**
 * Contrôle de cohérence de la configuration des hôtes (ADR 003). Fonctions pures, sans état.
 */
final class HostsConfigValidator
{
    /**
     * Suffixes publics à deux niveaux les plus courants : sans eux, `mariage.co.uk` aurait pour « domaine
     * enregistrable » `co.uk`. Heuristique volontairement courte, sans dépendance à la Public Suffix List
     * (ADR 003) ; à compléter si un domaine d'un autre registre est choisi en tâche 2.
     *
     * @var list<string>
     */
    private const array TWO_LEVEL_SUFFIXES = [
        'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'me.uk', 'ltd.uk', 'plc.uk',
        'com.au', 'net.au', 'org.au', 'co.nz', 'org.nz', 'co.jp', 'or.jp', 'ne.jp',
        'com.br', 'com.mx', 'com.ar', 'com.tr', 'co.za', 'co.in', 'com.sg', 'com.hk', 'com.cn',
    ];

    /**
     * Domaine enregistrable approché : les deux derniers labels, trois si les deux derniers forment un suffixe
     * à deux niveaux connu. `app.mariage.localhost` donne `mariage.localhost`.
     */
    public static function registrableDomain(string $host): string
    {
        $labels = explode('.', strtolower(trim($host, '.')));
        $count = count($labels);

        if ($count <= 2) {
            return implode('.', $labels);
        }

        $take = in_array(implode('.', array_slice($labels, -2)), self::TWO_LEVEL_SUFFIXES, true) ? 3 : 2;

        return implode('.', array_slice($labels, -$take));
    }

    /**
     * Liste des problèmes de configuration (vide si tout est cohérent).
     *
     * @param  array{app: string, admin: string|null, guest_domain: string|null, app_explicit: bool}  $hosts
     * @return list<string>
     */
    public static function problems(array $hosts, string $appUrl): array
    {
        $problems = [];
        $app = $hosts['app'];
        $admin = $hosts['admin'];
        $guest = $hosts['guest_domain'];

        if (! $hosts['app_explicit']) {
            $problems[] = 'APP_HOST est vide';
        }

        if ($admin === null || $admin === '') {
            $problems[] = 'ADMIN_HOST est vide';
        }

        if ($guest === null || $guest === '') {
            $problems[] = 'GUEST_DOMAIN est vide';
        }

        $configured = array_filter(['APP_HOST' => $app, 'ADMIN_HOST' => $admin, 'GUEST_DOMAIN' => $guest], fn (?string $host) => $host !== null && $host !== '');
        $seen = [];

        foreach ($configured as $name => $host) {
            if (isset($seen[$host])) {
                $problems[] = "{$name} est identique à {$seen[$host]} ({$host})";
            }
            $seen[$host] ??= $name;
        }

        if ($guest !== null && $guest !== '') {
            foreach (['APP_HOST' => $app, 'ADMIN_HOST' => $admin] as $name => $host) {
                if ($host !== null && $host !== '' && self::registrableDomain($host) === self::registrableDomain($guest)) {
                    $problems[] = "GUEST_DOMAIN ({$guest}) a le même domaine enregistrable que {$name} ({$host}) : les sites invités ne seraient plus isolés du back-office";
                }
            }
        }

        $urlHost = parse_url($appUrl, PHP_URL_HOST);

        if (! is_string($urlHost) || strtolower($urlHost) !== $app) {
            $problems[] = 'l\'hôte d\'APP_URL ('.(is_string($urlHost) ? $urlHost : 'absent').") diffère d'APP_HOST ({$app})";
        }

        if (parse_url($appUrl, PHP_URL_SCHEME) !== 'https') {
            $problems[] = 'APP_URL doit être en https (cookies Secure et __Host-)';
        }

        return $problems;
    }
}
