<?php

declare(strict_types=1);

namespace App\Support\Hosts;

/**
 * Les trois groupes d'hôtes de l'application (ADR 003). Sans état : la résolution se fait à chaque appel
 * depuis la configuration, pour rester sûre en mode worker (Octane).
 */
enum HostGroup: string
{
    case BackOffice = 'app';
    case Admin = 'admin';
    case Guest = 'guest';

    /**
     * Groupe d'un nom d'hôte (sans port), ou null si l'hôte n'appartient à aucun groupe.
     */
    public static function fromHost(string $host): ?self
    {
        $host = strtolower(rtrim($host, '.'));

        $app = config('hosts.app');
        $admin = config('hosts.admin');
        $guestDomain = config('hosts.guest_domain');

        return match (true) {
            is_string($app) && $host === $app => self::BackOffice,
            is_string($admin) && $host === $admin => self::Admin,
            is_string($guestDomain) && str_ends_with($host, '.'.$guestDomain) => self::Guest,
            default => null,
        };
    }

    /**
     * Nom du cookie de session de ce groupe (config/session.php, `cookies`).
     */
    public function sessionCookieName(): string
    {
        return config()->string("session.cookies.{$this->value}");
    }
}
