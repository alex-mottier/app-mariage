<?php

declare(strict_types=1);

namespace App\Support\Hosts;

/**
 * Forme d'un slug de site invité (`<slug>.<domaine invités>`), source unique (ADR 003) : la contrainte de route
 * (config/hosts.php) et, en tâche 14, la création du mariage la partagent, pour qu'un mariage créé soit toujours
 * accessible (un mariage « www » serait créé mais inaccessible).
 */
final class Slug
{
    /**
     * Noms refusés : ils ressembleraient à un service du produit ou à un enregistrement DNS d'usage courant.
     *
     * @var list<string>
     */
    public const array RESERVED = [
        'www', 'app', 'admin', 'api', 'mail', 'smtp', 'imap', 'pop', 'mx', 'ns1', 'ns2', 'ftp', 'cdn', 'static',
        'assets', 'auth', 'login', 'staging', 'stage', 'dev', 'test', 'demo-admin', 'status', 'support', 'help',
        'invites', 'invitations', 'billing', 'blog', 'docs', 'files', 'media', 's3', 'sso', 'webmail',
        'mta-sts', 'autoconfig', 'autodiscover',
    ];

    /**
     * Motif sans ancres, utilisable dans une contrainte de route : un seul label DNS (1 à 63 caractères, minuscules,
     * chiffres, tirets, ni au début ni à la fin) ; `--` interdit aux positions 3-4 (dont `xn--` : pas d'IDN ni
     * d'homographes) ; noms réservés refusés.
     */
    public static function pattern(): string
    {
        return '(?!..--)(?!(?:'.implode('|', self::RESERVED).')(?![a-z0-9-]))[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';
    }

    public static function isValid(string $slug): bool
    {
        return preg_match('/^(?:'.self::pattern().')$/D', $slug) === 1;
    }
}
