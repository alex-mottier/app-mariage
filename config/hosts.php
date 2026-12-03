<?php

declare(strict_types=1);

/*
 * Noms d'hôtes des trois groupes de routes (ADR 003). Seule source : l'environnement, jamais de nom en dur
 * dans le code. Les mêmes variables alimentent le Caddyfile local et Compose (.env.docker).
 *
 * - app          : back-office (couples, invités connectés comme membres), ex. app.mariage.localhost
 * - admin        : console plateforme, ex. admin.mariage.localhost (groupe absent si non défini)
 * - guest_domain : domaine des sites invités, un sous-domaine par mariage `<slug>.<guest_domain>`
 *                  (groupe absent si non défini). Domaine distinct de celui du back-office (ADR 003).
 */

$reservedSlugs = [
    'www', 'app', 'admin', 'api', 'mail', 'smtp', 'imap', 'pop', 'mx', 'ns1', 'ns2', 'ftp', 'cdn', 'static',
    'assets', 'auth', 'login', 'staging', 'stage', 'dev', 'test', 'demo-admin', 'status', 'support', 'help',
    'invites', 'invitations', 'billing', 'blog', 'docs', 'files', 'media', 's3', 'sso', 'webmail',
];

$appUrlHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST);

return [

    'app' => (string) (env('APP_HOST') ?: (is_string($appUrlHost) ? $appUrlHost : 'localhost')),

    'admin' => env('ADMIN_HOST') ?: null,

    'guest_domain' => env('GUEST_DOMAIN') ?: null,

    // Vrai si APP_HOST est renseigné (sinon l'hôte est déduit d'APP_URL, toléré en local seulement).
    'app_explicit' => (bool) env('APP_HOST'),

    /*
     * Noms de sous-domaine interdits comme slug de mariage : ils ressembleraient à un service du produit.
     */
    'reserved_slugs' => $reservedSlugs,

    /*
     * Forme d'un `<slug>` de site invité : un seul label DNS (pas de point), minuscules, chiffres et tirets.
     * Refusés : `--` en positions 3-4 (dont `xn--`, noms IDN et homographes) et les noms réservés ci-dessus.
     */
    'slug_pattern' => '(?!..--)(?!(?:'.implode('|', $reservedSlugs).')(?![a-z0-9-]))[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?',

];
