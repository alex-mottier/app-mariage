<?php

declare(strict_types=1);

namespace App\Support\Hosts;

/**
 * Contrôle de la configuration d'hôtes ACTIVE (config/hosts.php, app.url), pour tous les points d'entrée :
 * la middleware HTTP (EnsureHostConfiguration) et la commande `hosts:check` (entrypoint des conteneurs).
 * La logique de validation vit dans HostsConfigValidator ; ce service ne fait que lire la configuration.
 */
final class HostsConfiguration
{
    /**
     * Environnements où la garde ne s'applique pas : développement et tests.
     *
     * @var list<string>
     */
    public const array EXEMPT_ENVIRONMENTS = ['local', 'testing'];

    /**
     * @return list<string> problèmes de la configuration active (vide si elle est cohérente)
     */
    public static function problems(): array
    {
        $admin = config('hosts.admin');
        $guestDomain = config('hosts.guest_domain');

        return HostsConfigValidator::problems(
            [
                'app' => config()->string('hosts.app', ''),
                'admin' => is_string($admin) ? $admin : null,
                'guest_domain' => is_string($guestDomain) ? $guestDomain : null,
                'app_explicit' => config()->boolean('hosts.app_explicit', false),
            ],
            config()->string('app.url'),
        );
    }

    /**
     * Message d'erreur unique pour les problèmes donnés.
     *
     * @param  list<string>  $problems
     */
    public static function message(array $problems): string
    {
        return 'Configuration des hôtes invalide (ADR 003) : '.implode(' ; ', $problems).'.';
    }
}
