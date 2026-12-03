# ADR 003 : Domaine invités distinct, trois groupes d'hôtes, cookies `__Host-`

- Statut : accepté
- Date : 2026-12-03
- Source : `infra.md` (vault, décision « domaine séparé » du 2026-12-02), `securite.md` (S3, S4)

## Contexte

Les sites invités affichent du contenu composé par les mariés (éditeur de blocs) et sont ouverts par des liens imprimés en QR. Un script injecté dans un bloc (S4) ou un cookie posé depuis un site invité ne doit jamais atteindre le back-office, la console plateforme ni le site d'un autre mariage (S3). Les QR imprimés rendent le nom de domaine invités impossible à changer après coup.

## Décision

**Deux domaines, trois groupes d'hôtes**, servis par la même application et la même image.

| Groupe        | Hôte                          | Contenu                                    |
| ------------- | ----------------------------- | ------------------------------------------ |
| Back-office   | `app.<domaine-back-office>`   | couples, équipe, Fortify et Passkeys       |
| Admin         | `admin.<domaine-back-office>` | console plateforme (TOTP obligatoire, S11) |
| Sites invités | `<slug>.<domaine-invités>`    | un sous-domaine par mariage                |

- Le **domaine invités est distinct** du domaine back-office : ce n'est jamais un sous-domaine de celui-ci, et inversement (test).
- **Les e-mails partent du domaine back-office** (SPF, DKIM, DMARC d'un sous-domaine d'envoi dédié). Un site invité abusif ne salit ni la réputation d'envoi ni le domaine de connexion.
- **Cookies host-only** : `SESSION_DOMAIN` toujours vide, cookie de session `__Host-…-session` (donc `Secure`, `Path=/`, sans `Domain`), `HttpOnly`, `SameSite=Lax`. Ces valeurs sont **fixées dans `config/session.php`**, sans variable d'environnement : elles ne peuvent pas être affaiblies par une configuration. Le préfixe `__Host-` interdit à un site frère de lire ou de remplacer le cookie.
- **Cookie XSRF** : le nom `XSRF-TOKEN` est fixé par Laravel et lu par le client d'Inertia ; pas de préfixe `__Host-`. Il reste `Secure`, `SameSite=Lax`, sans `Domain` (host-only) et ne contient que le jeton CSRF, lié à la session de l'hôte.
- **Hôtes configurés par l'environnement** (`APP_HOST`, `ADMIN_HOST`, `GUEST_DOMAIN`, lus dans `config/hosts.php`), jamais écrits en dur. `APP_HOST` vide : hôte d'`APP_URL`. `ADMIN_HOST` ou `GUEST_DOMAIN` vide : le groupe n'existe pas (cas d'un poste sans la pile Docker).
- **Routes** : `routes/web.php` (back-office), `routes/admin.php`, `routes/guest.php` (avec `{slug}`, un seul label DNS), chargées par `bootstrap/app.php` chacune sous son hôte. Les routes d'authentification (Fortify, Passkeys) n'existent que sous l'hôte du back-office. Tout autre hôte répond 404 ; le proxy local répond 421 à un hôte inconnu.
- **TLS en production** : deux certificats wildcard Let's Encrypt en DNS-01 (`*.<domaine-back-office>` ou `app.` et `admin.` seuls, et `*.<domaine-invités>`), via le plugin certbot Infomaniak, **à mettre en place en jalon JD**.
- **Public Suffix List** : option **plus tard**, quand les mariages se compteront en centaines : inscrire le domaine invités rendrait les navigateurs hostiles à tout cookie `Domain` partagé entre sites (défense en plus de `__Host-`). Demande publique, délai de plusieurs semaines : à lancer bien avant l'inscription libre, pas avant d'avoir un domaine définitif.

## Noms réels

**À fixer en tâche 2 (JD) par Alex** : achat des deux domaines et délégation DNS à Infomaniak. Tant qu'ils ne sont pas choisis, `<domaine-back-office>` et `<domaine-invités>` sont des paramètres ; seul le fichier d'environnement de la production les connaîtra.

## Hôtes locaux (pile Docker, ports de `.env.docker`)

- Back-office : `https://app.mariage.localhost:8443`
- Admin : `https://admin.mariage.localhost:8443`
- Sites invités : `https://<slug>.invites.localhost:8443` (ex. `demo`)

`*.localhost` se résout vers 127.0.0.1 sans configuration ; la CA locale de Caddy sert le TLS (`make trust`). `invites.localhost` n'est pas un sous-domaine de `mariage.localhost` : la séparation des domaines est donc déjà celle de la production. Herd (`app-mariage.test`) reste un accès de secours : hôte déduit d'`APP_URL`, sans admin ni sites invités.

## Vérification

- Tests Pest (`tests/Feature/Hosts/`) : routage par hôte, attributs `Set-Cookie`, et un « navigateur » (`tests/Support/BrowserCookieJar.php`, règles RFC 6265bis) qui rejoue les vrais en-têtes sur les vrais noms d'hôtes : le cookie du back-office n'est envoyé ni à l'admin ni à un site invité, deux sites invités ne partagent rien, un `__Host-` avec `Domain` est refusé.
- `scripts/check-cookie-isolation.sh` (`make check-cookies`) : même contrôle avec curl et un pot à cookies sur la pile Docker, en lecture seule.
- Pas de navigateur piloté (Playwright, etc.) : il n'est pas dans les dépendances du projet. À reconsidérer avec les tests de bout en bout (tâche 17 et suivantes).

## Conséquences

- Un XSS sur un site invité ne lit ni ne pose de cookie du back-office ; deux mariages ne partagent aucun cookie.
- Surcoût : un second domaine (~CHF 15/an) et un second certificat wildcard à renouveler.
- Pas de session partagée entre `app.` et `admin.` : la connexion à la console est distincte (voulu, S11).
- Hors de cette décision : en-têtes (`Referrer-Policy`, CSP, HSTS : tâches 31 et suivantes), résolution du mariage par slug (tâche 14), liens d'invitation et session foyer (tâche 31).
