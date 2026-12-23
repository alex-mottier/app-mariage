<?php

declare(strict_types=1);

use App\Support\Hosts\Slug;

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

    // Les noms d'hôtes sont insensibles à la casse : tout est normalisé en minuscules (sans point final).
    'app' => strtolower(rtrim((string) (env('APP_HOST') ?: (is_string($appUrlHost) ? $appUrlHost : 'localhost')), '.')),

    'admin' => env('ADMIN_HOST') ? strtolower(rtrim((string) env('ADMIN_HOST'), '.')) : null,

    'guest_domain' => env('GUEST_DOMAIN') ? strtolower(rtrim((string) env('GUEST_DOMAIN'), '.')) : null,

    // Vrai si APP_HOST est renseigné (sinon l'hôte est déduit d'APP_URL, toléré en local seulement).
    'app_explicit' => (bool) env('APP_HOST'),

    // Site invité (tâche 28c, S2) : requêtes par minute et par adresse IP sur tout le groupe invité, 404 compris (limiteur
    // `guest-site`).
    'guest_rate_limit' => (int) env('GUEST_RATE_LIMIT', 120),

    // Liens d'invitation `/i/*` (tâche 31b, S2) : requêtes par minute et par adresse IP, en plus de la limite ci-dessus
    // (limiteur `guest-invitation`). Un lien s'ouvre une fois par visite : 30 laisse passer un Wi-Fi de lieu partagé
    // (GET et POST du bouton comptés) et freine l'essai de jetons. Les 429 sont comptés au journal (`guest.rate_limited`).
    'guest_invitation_rate_limit' => (int) env('GUEST_INVITATION_RATE_LIMIT', 30),

    // Page d'acceptation d'un lien d'accès `/invitation/{jeton}` (tâche 22c2, S1, m319), hôte `app` : GET par IP (limiteur
    // `access-link-page`) ; POST par compte et par IP (limiteur `access-link-accept`). Un dépassement écrit un événement de
    // plateforme `access_link.throttled`, sans le jeton.
    'access_link_page_rate_limit' => (int) env('ACCESS_LINK_PAGE_RATE_LIMIT', 30),
    'access_link_accept_user_rate_limit' => (int) env('ACCESS_LINK_ACCEPT_USER_RATE_LIMIT', 10),
    'access_link_accept_ip_rate_limit' => (int) env('ACCESS_LINK_ACCEPT_IP_RATE_LIMIT', 20),

    // Envois de réponses `POST /repondre` (tâche 32a) : requêtes par minute et par IP, en plus de `guest-site`.
    'guest_rsvp_rate_limit' => (int) env('GUEST_RSVP_RATE_LIMIT', 20),

    // Envois de réponses par foyer et par heure (tâche 32b, m135) : plafonne les lignes écrites par le détenteur d'un lien, quel que soit le nombre d'adresses IP.
    'guest_rsvp_household_rate_limit' => (int) env('GUEST_RSVP_HOUSEHOLD_RATE_LIMIT', 30),

    // Écritures d'allergies par foyer et par heure (tâche 34b2, m378) : plafonne les envois qui portent de la santé, refusés ou non, donc les entrées de journal qu'un refus répété écrirait.
    'guest_health_rate_limit' => (int) env('GUEST_HEALTH_RATE_LIMIT', 10),

    // Slugs réservés et motif de route : source unique App\Support\Hosts\Slug (réutilisée à la création du mariage).
    'reserved_slugs' => Slug::RESERVED,

    'slug_pattern' => Slug::pattern(),

];
