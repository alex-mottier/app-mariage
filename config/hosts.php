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

$appUrlHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST);

return [

    'app' => (string) (env('APP_HOST') ?: (is_string($appUrlHost) ? $appUrlHost : 'localhost')),

    'admin' => env('ADMIN_HOST') ?: null,

    'guest_domain' => env('GUEST_DOMAIN') ?: null,

    /*
     * Forme d'un `<slug>` de site invité : un seul label DNS (pas de point), minuscules, chiffres et tirets.
     */
    'slug_pattern' => '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?',

];
