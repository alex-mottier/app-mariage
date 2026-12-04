# ADR 003 : Domaine invités distinct, trois groupes d'hôtes, sessions liées à l'hôte

- Statut : accepté
- Date : 2026-12-03 (révisé le même jour après les relectures de la PR #18)
- Source : `infra.md` (vault, décision « domaine séparé » du 2026-12-02), `securite.md` (S3, S4)

## Contexte

Les sites invités affichent du contenu composé par les mariés (éditeur de blocs) et sont ouverts par des liens imprimés en QR. Un script injecté dans un bloc (S4) ou un cookie posé depuis un site invité ne doit jamais atteindre le back-office, la console plateforme ni, autant que possible, le site d'un autre mariage (S3). Les QR imprimés rendent le nom de domaine invités impossible à changer après coup.

## Décision

**Deux domaines, trois groupes d'hôtes**, servis par la même application et la même image.

| Groupe        | Hôte                          | Contenu                                    |
| ------------- | ----------------------------- | ------------------------------------------ |
| Back-office   | `app.<domaine-back-office>`   | couples, équipe, Fortify et Passkeys       |
| Admin         | `admin.<domaine-back-office>` | console plateforme (TOTP obligatoire, S11) |
| Sites invités | `<slug>.<domaine-invités>`    | un sous-domaine par mariage                |

- Le **domaine invités est distinct** du domaine back-office : ni l'un ni l'autre n'est un sous-domaine de l'autre, et ils n'ont pas le même domaine enregistrable. Hors `local` et `testing`, cela est **vérifié à chaque requête** (voir « Garde de configuration »).
- **Les e-mails partent du domaine back-office** (SPF, DKIM, DMARC d'un sous-domaine d'envoi dédié). Un site invité abusif ne salit ni la réputation d'envoi ni le domaine de connexion.
- **Hôtes configurés par l'environnement** (`APP_HOST`, `ADMIN_HOST`, `GUEST_DOMAIN`, lus dans `config/hosts.php`), jamais écrits en dur. Les noms sont normalisés en minuscules (sans point final). En local, `APP_HOST` vide : hôte d'`APP_URL` ; `ADMIN_HOST` ou `GUEST_DOMAIN` vide : le groupe n'existe pas (poste sans la pile Docker).
- **Routes** : `routes/web.php` (back-office), `routes/admin.php`, `routes/guest.php` (avec `{slug}`), chargées par `bootstrap/app.php` chacune sous son hôte. Les routes d'authentification (Fortify, Passkeys) n'existent que sous l'hôte du back-office. Une route d'un groupe répond 404 sur les autres hôtes ; un hôte inconnu répond 404 côté Laravel et 421 côté proxy local. **Exceptions sans hôte** : `/up` (santé, voulu), `storage/{path}` (désactivée hors `local`, voir ci-dessous) et, en développement seulement, `_boost` et `_inertia/devtools` (actifs uniquement avec `APP_ENV=local` : recette et production ne doivent jamais l'être : `APP_ENV` différent de `local` et `INERTIA_DEVTOOLS_ENABLED=false` explicite dans leur environnement, à poser en JD).
- **Back-office d'un mariage** : `/w/{wedding}` sur l'hôte `app.`, après `auth`. Le mariage est lié par son **slug** (déjà public par le sous-domaine, unique, immuable) ; un id n'est pas accepté. `ResolveBackOfficeWedding` s'exécute avant la liaison des paramètres (priorité devant `SubstituteBindings`), retrouve le mariage, vérifie l'ability `access-wedding` (accordée par une appartenance du compte au mariage, tâche 18), puis pose le `WeddingContext`. **Un mariage inconnu et un mariage interdit répondent le même 404** (même corps, une seule requête) : l'existence d'un mariage n'est pas révélée. Toute liaison d'un `Wedding` (`Wedding::resolveRouteBinding`), quel que soit le nom du paramètre, rend le mariage du contexte ou échoue sans contexte (500, fail-closed). Le groupe invité pose `wedding.guest` de la même façon d'après le sous-domaine.
- **Slugs** : un seul label DNS, 1 à 63 caractères, minuscules, chiffres et tirets ; `--` interdit aux positions 3-4 (donc `xn--` : pas de noms IDN ni d'homographes) ; noms réservés refusés (`www`, `app`, `admin`, `api`, `mail`, `staging`, `mta-sts`, `autoconfig`, `autodiscover`…). Liste et motif ont **une source unique**, `App\Support\Hosts\Slug` (`Slug::RESERVED`, `Slug::pattern()`, `Slug::isValid()`), lue par la contrainte de route **et** par le modèle `Wedding`, qui valide le slug à chaque écriture (sinon un mariage « www » serait créé mais inaccessible). Unicité : index unique sensible à la casse (un slug valide est toujours en minuscules). Un slug valide sans mariage répond 404 sur son sous-domaine ; `ResolveGuestWedding` (posé sur tout le groupe invité) fixe alors le `WeddingContext`.

### Sessions : un cookie par groupe, session liée à l'hôte

- **Cookie de session** `__Host-app-session`, `__Host-admin-session` ou `__Host-guest-session` selon le groupe de l'hôte (choisi à chaque requête par `StartHostBoundSession`, sans état statique : sûr en mode worker). `Secure`, `HttpOnly`, `SameSite=Lax`, `Path=/`, **sans `Domain`** (host-only). Ces valeurs sont **fixées dans `config/session.php`**, sans variable d'environnement : une configuration ne peut pas les affaiblir.
- Laravel lie la valeur chiffrée au **nom** du cookie : une valeur recopiée sous un autre nom (de `app.` vers `admin.`, d'un site invité vers `app.`) est rejetée. Les deux sites invités partagent le même nom : l'**hôte exact est donc enregistré dans la session**, et une session qui arrive sur un autre hôte (`autre.` avec le cookie de `demo.`) est vidée et son identifiant régénéré. L'ancienne session n'est pas détruite : elle reste valable sur son hôte d'origine. Une **session** ouverte sur `app.` ne donne donc pas accès à `admin.` ; **mais** le cookie « se souvenir de moi » (`remember_web_*`) n'est lié à aucun hôte (voir « Limites connues » : R1).
- Le préfixe `__Host-` empêche le **navigateur** de partager ou de remplacer ce cookie ; la liaison à l'hôte empêche qu'une valeur recopiée à la main (curl, proxy) soit acceptée sur un autre hôte.
- **`XSRF-TOKEN`** garde son nom : un préfixe serait **inutile**. Sa valeur n'est acceptée que si elle correspond au jeton CSRF stocké dans la session `__Host-` de l'hôte (jeton de synchronisation) : un `XSRF-TOKEN` imposé de l'extérieur ne permet donc aucune requête forgée. Il reste `Secure`, `SameSite=Lax`, host-only.

### Garde de configuration

`EnsureHostConfiguration` (première middleware globale) lève une erreur explicite à **chaque requête**, `/up` compris, hors `local` et `testing`, si : `APP_HOST`, `ADMIN_HOST` ou `GUEST_DOMAIN` est vide ; deux de ces hôtes sont identiques ; `GUEST_DOMAIN` a le même domaine enregistrable que `APP_HOST` ou `ADMIN_HOST` ; l'hôte d'`APP_URL` diffère d'`APP_HOST` (le RP ID de Passkeys et les liens des e-mails en viennent) ; `APP_URL` n'est pas en https.

- **Hors HTTP** : la commande `php artisan hosts:check` (même logique : `HostsConfiguration`, partagée avec la middleware) sort en code 1 si la configuration est fausse. `docker/entrypoint.sh` la lance avant `exec` pour **tous les rôles** (app, worker, ssr, et un scheduler s'il existe) quand `APP_ENV` n'est ni `local` ni `testing` : un conteneur mal configuré refuse de démarrer (les notifications mises en file, qui fabriquent leurs URL depuis `APP_URL`, ne passeraient pas à côté). L'entrypoint n'est pas exécuté pendant le build de l'image ni en CI.
- **Image de production** : la cible `prod` pose `IMAGE_TARGET=prod` ; son entrypoint **refuse** de démarrer avec `APP_ENV` à `local`, `testing` ou vide : `local` couperait d'un coup la garde et réactiverait devtools et route `storage`.
- **Pourquoi à la requête et non au démarrage** : un échec au démarrage casserait `artisan` (`package:discover` pendant le build de l'image, migrations, `optimize`) et la CI, qui n'ont aucun hôte à servir. Une requête en erreur rend le déploiement visiblement malade (le healthcheck `/up` échoue) sans bloquer les outils.
- **Domaine enregistrable** : heuristique documentée dans `HostsConfigValidator` : les deux derniers labels, trois si les deux derniers sont un suffixe à deux niveaux connu (`co.uk`, `com.au`…). Sans dépendance à la Public Suffix List. À compléter si le domaine choisi en tâche 2 relève d'un autre registre.

### TLS, noms réels, hôtes locaux

- **TLS en production** : deux certificats wildcard Let's Encrypt en DNS-01 (`*.<domaine-invités>` et le back-office), via le plugin certbot Infomaniak, **à mettre en place en jalon JD**.
- **Noms réels** : à fixer en tâche 2 (JD) par Alex : achat des deux domaines et délégation DNS à Infomaniak. D'ici là, `<domaine-back-office>` et `<domaine-invités>` sont des paramètres.
- **Hôtes locaux** (pile Docker, ports de `.env.docker`) : `https://app.mariage.localhost:8443`, `https://admin.mariage.localhost:8443`, `https://<slug>.invites.localhost:8443` (ex. `demo`). `*.localhost` se résout vers 127.0.0.1 ; la CA locale de Caddy sert le TLS (`make trust`). `invites.localhost` n'est pas un sous-domaine de `mariage.localhost`. Herd (`app-mariage.test`) reste un accès de secours (hôte d'`APP_URL`, sans admin ni sites invités).

## Limites connues et actions pour JD

- **R1 : le cookie « se souvenir de moi » contourne la liaison à l'hôte.** `remember_web_*` n'a qu'un nom et le garde `web` est commun aux trois hôtes : avec « Se souvenir de moi » sur `app.`, ce cookie seul connecterait l'utilisateur sur `admin.` dès qu'une route y utiliserait `auth` (vérifié par la relecture sécurité). **Non exploitable aujourd'hui** : aucune route d'`admin.` ni de site invité n'utilise `auth`, et un test (`protects no admin or guest route with the shared web guard`) l'impose. À faire plus tard :
    - **S11** : un garde `admin` dédié, sans « Se souvenir de moi », un TOTP vérifié dans la session de `admin.`, et un test de rejeu de `remember_web_*` d'`app.` vers `admin.` ;
    - **tâche 31** : un site invité n'utilise **jamais** le garde `web`.

- **Sites invités _same-site_ entre eux** tant que le domaine invités n'est pas dans la Public Suffix List : `SameSite=Lax` ne les sépare pas, et un site invité piégé (S4) peut poser, avec `Domain=<domaine-invités>`, un cookie **sans préfixe** sur tous les autres. Le cookie de session n'est pas touché (`__Host-`, host-only), mais pas un `XSRF-TOKEN` : effet = erreurs **419** sur les RSVP d'autres mariages, ou en-tête trop gros (« bombe à cookies ») : un déni de service, **pas** une requête forgée. Pour la tâche 23 : aucune route invitée exemptée de CSRF ; envisager de passer le jeton par une prop plutôt que par le cookie sur le site invité.
- **Public Suffix List** : option à lancer **dès que le domaine invités est définitif**, sans attendre « des centaines de mariages » : le délai de propagation se compte en mois. Une entrée de la section _private_ reste compatible avec un wildcard Let's Encrypt (à confirmer à la demande). Elle règle le fond de la limite précédente.
- **Recette sur `staging.`** (`infra.md`) : _same-site_ avec la production, elle pourrait poser `XSRF-TOKEN` ou les cookies non chiffrés `appearance` (le cookie `sidebar_state` a disparu avec la coquille UI, tâche 12) sur la production. À faire en JD : un domaine de recette séparé, ou au minimum un `APP_KEY` distinct ; et liste blanche (`light`, `dark`, `system`) pour `appearance` dans `HandleAppearance` (la valeur est insérée dans une chaîne JS).
- **E-mails** : sur le **domaine invités**, qui n'envoie jamais rien : SPF `v=spf1 -all`, DMARC `p=reject` et MX nul (RFC 7505), sinon de fausses « invitations » peuvent l'usurper. Sur le domaine d'envoi du back-office : SPF, DKIM, DMARC (tâche 47).
- **Liens des e-mails** : l'hôte d'une URL générée vient de la route (sûr), mais son **port** vient de l'en-tête `Host` de la requête : avec `Host: app…:1234`, un lien de réinitialisation devient cassé (le jeton ne fuit pas). Les liens envoyés par une file de jobs utilisent `APP_URL`. En production, le proxy ne sert que 443 ; ne jamais passer à `trustProxies('*')` : si un répartiteur de charge arrive, lister ses adresses.
- **`storage/{path}`** : route du disque `local`, signée mais sans hôte (donc valable sur tous les hôtes, y compris invités) : `serve => false` hors `local`/`testing`. Aucun fichier sensible (PDF des QR, exports : S16) ne va sur le disque `local` : S3 privé.
- **Routes de paquets** : `routes/web.php` charge `vendor/laravel/passkeys/routes/routes.php` ; une mise à jour du paquet qui déplace ce fichier fait échouer le démarrage (sûr) et le test `serves the Passkeys routes under the back-office host only` : à surveiller dans les PR Renovate.
- **Safari** refuse un cookie `Secure` sur `http://localhost` : utiliser la pile Docker en HTTPS.

## Vérification

- Tests Pest (`tests/Feature/Hosts/`) : routage par hôte, slugs, Passkeys sous le seul back-office, attributs `Set-Cookie`, garde de configuration, **rejeu** d'un cookie de session (de `demo.` vers `autre.`, de `app.` vers `admin.`, d'un site invité vers `app.` et inversement) avec requêtes enchaînées dans le même processus, et un « navigateur » (`tests/Support/BrowserCookieJar.php`, règles RFC 6265bis) qui rejoue les vrais en-têtes sur les vrais noms d'hôtes.
- `scripts/check-cookie-isolation.sh` (`make check-cookies`) : contrôle avec curl et un pot à cookies sur la pile Docker. Chaque GET crée une ligne de session en base ; le script ne modifie rien d'autre.
- Pas de navigateur piloté (Playwright, etc.) : il n'est pas dans les dépendances du projet. À reconsidérer avec les tests de bout en bout (décision d'Alex).

## Conséquences

- Un XSS sur un site invité ne lit ni ne pose de cookie de session du back-office ; deux mariages ne partagent aucune session (limite : cookies sans préfixe, voir ci-dessus, tant que la PSL n'est pas en place).
- Surcoût : un second domaine (~CHF 15/an) et un second certificat wildcard à renouveler.
- Pas de session partagée entre `app.` et `admin.` : la connexion à la console est distincte (voulu, S11).
- Hors de cette décision : en-têtes (`Referrer-Policy`, CSP, HSTS : tâches 31 et suivantes), memberships et Policies du back-office (tâche 20), liens d'invitation et session foyer (tâche 31).
