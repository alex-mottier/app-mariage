<?php

declare(strict_types=1);

namespace App\Support\Hosts;

/**
 * Clé de limiteur d'après l'adresse IP du client (tâches 28c et 31b) : IPv4 inchangée, IPv4 mappée en IPv6 ramenée à
 * l'IPv4, autre IPv6 ramenée à son préfixe /64 : un attaquant qui dispose d'un /64 n'a qu'un compteur (et n'écrit qu'une
 * entrée de cache).
 */
final class ClientKey
{
    public static function of(string $ip): string
    {
        $packed = inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
