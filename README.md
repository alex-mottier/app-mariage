# App mariage

Voir `CLAUDE.md` (règles, commandes, sécurité) et `docs/adr/` (décisions d'architecture).

## Démarrage local (Docker, conditions de prod)

Prérequis : Docker Desktop lancé. Un seul Dockerfile (cibles `dev` et `prod`) produit l'image commune à `app`, `worker` et `ssr` (ADR 004).

```bash
make up        # crée .env.docker (APP_KEY générée), construit l'image, les assets et le bundle SSR, migre, démarre
make trust     # une seule fois, par vous : installe la CA locale dans votre trousseau (voir ci-dessous)
make seed      # données fictives (test@example.com / password), idempotent
make test      # Pint + Larastan 9 + Pest + Vite+ (lint, format) + tsc + types générés, dans un conteneur jetable (SQLite en mémoire)
make test-pg   # Pest sur Postgres 19 (base dédiée app_mariage_test ; la base de dev n'est jamais touchée)
make down      # arrête les conteneurs (données conservées) ; make reset supprime aussi les volumes
make help      # toutes les cibles : logs, shell, reload, build, deps, job-test, up-prod...
```

| Service                     | URL locale (par défaut)                                                                        |
| --------------------------- | ---------------------------------------------------------------------------------------------- |
| Back-office                 | https://app.mariage.localhost:8443                                                             |
| Admin plateforme            | https://admin.mariage.localhost:8443                                                           |
| Sites invités               | https://`<slug>`.invites.localhost:8443 (ex. `demo`, `autre` ; un slug sans mariage : 404)     |
| Mailpit (e-mails)           | http://localhost:8025 (SMTP 1025)                                                              |
| Stockage S3 (console / API) | http://localhost:12535 / http://localhost:8333 (SeaweedFS, bucket privé `app-mariage-local`)   |
| PostgreSQL 19               | `localhost:5433` (base `app_mariage`, utilisateur `app`, mot de passe fictif de `.env.docker`) |

- **Ports** : 443, 80 et 5432 sont pris par Herd et Postgres Homebrew sur ce Mac ; HTTPS est donc sur **8443** et Postgres sur **5433**. Tout est dans `.env.docker` (`HTTPS_PORT`, `POSTGRES_HOST_PORT`...) : si Herd est coupé, mettre `HTTPS_PORT=443` et `APP_URL` en conséquence. Aucun nom d'hôte n'est en dur : `APP_HOST`, `ADMIN_HOST` et `GUEST_DOMAIN` (Caddyfile, Laravel et Compose les lisent là). `*.localhost` se résout vers 127.0.0.1 dans les navigateurs sans configuration.
- **Hôtes et cookies** (ADR 003) : trois groupes de routes, un par hôte (`app.` back-office, `admin.`, `<slug>.invites.…` sites invités), lus dans `config/hosts.php` ; un hôte inconnu répond 404. Un cookie de session par groupe (`__Host-app-session`, `__Host-admin-session`, `__Host-guest-session`), lié à l'hôte côté serveur (`StartHostBoundSession`), `Secure`, `HttpOnly`, `SameSite=Lax`, sans `Domain` (fixé dans `config/session.php`, non configurable) ; hors `local` et `testing`, une configuration d'hôtes incohérente fait échouer chaque requête (`EnsureHostConfiguration`). En HTTP simple sur un autre nom que `localhost`, le navigateur le refuse, d'où le HTTPS local. **Après le merge de cette évolution** : `make reload` (Octane garde le code en mémoire), puis `make check-cookies`, puis se reconnecter (les noms de cookie changent, les anciennes sessions sont abandonnées) ; les lignes `SESSION_*` d'un ancien `.env.docker` sont ignorées et peuvent être retirées. `make check-cookies` vérifie, avec curl et un pot à cookies, l'isolation entre hôtes sur la pile en cours (lecture seule) ; les tests Pest équivalents sont dans `tests/Feature/Hosts/`.
- **Multi-mariages** (S5) : un site invité n'existe que si le mariage existe (table `weddings`, slug validé par `App\Support\Hosts\Slug`, immuable) ; le back-office d'un mariage est sous `/w/{slug}`. **Après le merge de cette évolution** (la base de dev n'est pas migrée automatiquement tant que le conteneur n'est pas relancé) : `make reload`, `make migrate`, `make seed` (crée les mariages fictifs `demo` et `autre`), puis `make check-cookies` ; sans `make seed`, `https://demo.invites.localhost:8443` répond 404. Détail : `CLAUDE.md`, section « Règles d'isolation ».
- **Toujours actif** : tous les services sont en `restart: unless-stopped`. Ils redémarrent avec Docker Desktop (activer « Start Docker Desktop when you sign in »). Pas besoin de relancer `make up`.
- **HTTPS** : Caddy (dans FrankenPHP) signe avec sa CA locale. `make trust` copie `root.crt` depuis le conteneur et l'ajoute à votre trousseau de session (`security add-trusted-cert`, sans sudo, macOS demande confirmation) ; `make untrust` la retire. Firefox a son propre magasin : importer `docker/.local/caddy-root.crt`. Sans `make trust`, le navigateur affiche un avertissement ; avec curl : `curl --cacert docker/.local/caddy-root.crt https://app.mariage.localhost:8443/`.
- **Code monté** (cible `dev`) : `vendor` et `node_modules` vivent dans des volumes Docker (binaires Linux). Après une modification PHP, `make reload` (Octane garde le code en mémoire) ; après une modification front, `make build` ; après un changement de lockfile, `make deps`.
- **Cible prod** : `make up-prod` remplace app, worker et ssr par l'image autonome (sans montage, sans Composer ni pnpm, assets et SSR dans l'image, utilisateur non root, `APP_ENV=production` et `APP_DEBUG=false` imposés par `compose.prod.yaml`), comme en JD. Mêmes ports ; `make up` revient à la cible dev.
- **Vite de l'hôte** : `VITE_HOT_FILE` (dans `.env.docker`) pointe vers un fichier inexistant : un `composer dev` lancé sur l'hôte ne détourne jamais les assets du conteneur, qui sert toujours `/build/…`.
- **Fichier `.env` vide** : `make env` crée un `.env` vide s'il manque (point de montage du masque). Sur un clone neuf, `cp .env.example .env` l'écrase sans problème.
- **Job de test** : `make job-test` envoie un job (`app:queue-smoke-test`) et affiche la ligne de log émise par le conteneur `worker`.
- **Journaux** : `make logs` (ou `make logs s=worker`). Le proxy ne journalise jamais `/i/*`, ni les query strings, `Referer` ou cookies (S2). Rotation Docker : 5 fichiers de 10 Mo.
- **Secrets** : `.env.docker` est ignoré par git ; il ne contient que des valeurs de développement fictives. Le `.env` de Laravel n'est pas lu par Docker (masqué dans le conteneur).
- **Images** : épinglées par tag précis et digest (FrankenPHP 1.14.1 / PHP 8.5, Node 26 LTS, Postgres 19.0, Mailpit 1.34.1, Composer 2.11.3). Le stockage S3 local est **SeaweedFS 4.56** (image officielle `chrislusf/seaweedfs`, service `s3`) : MinIO n'a plus d'image officielle ni de correctifs (ADR 006). Les buckets `app-mariage-local` et `app-mariage-local-test` (tests) sont créés au démarrage et restent privés ; la télémétrie est coupée. `make test` et `make test-pg` exécutent le test de contrat `tests/Feature/Storage/S3StorageTest.php` contre ce service (bucket `-test`) ; il est sauté tout seul si le S3 est injoignable (Herd, poste sans la pile) sauf si `S3_REQUIRED=true` (`make test`, `make test-pg` et la CI, voir « CI »).

### Sans Docker (Herd ou serveur PHP local)

```bash
composer install && pnpm install
cp .env.example .env && php artisan key:generate
pnpm build
php artisan octane:start --server=frankenphp   # http://127.0.0.1:8000
```

Prérequis : PHP 8.4+, Composer 2, Node 24+ (l'image Docker utilise Node 26 LTS), pnpm 12 (version imposée par `packageManager` ; `corepack` ou `npm i -g pnpm@12.25.1`). Le premier `octane:start` télécharge le binaire FrankenPHP dans le dépôt (ignoré par git). `.env.example` met sessions et cache en `database` : il faut un Postgres 19 local (base et utilisateur de `DB_*`) puis `php artisan migrate`. Sans base, mettre `SESSION_DRIVER=file` et `CACHE_STORE=file` pour servir la page d'accueil. Sur l'hôte, lancer `pnpm build` avant `composer test` : les tests Feature rendent les pages Inertia et ont besoin de `public/build/manifest.json` (`make test` et la CI le font déjà).

## À faire par Alex : GitHub (tâche 3, dernier critère)

Rien n'a été créé sur GitHub par l'agent.

1. Créer le dépôt **privé** `app-mariage` (compte personnel ou organisation) : `gh repo create app-mariage --private --source=. --remote=origin` (sans `--push`), ou via l'interface web, sans README ni licence.
2. Créer `main` (elle n'existe pas encore en local) avec un commit vide, y raccrocher `chore/bootstrap`, puis pousser :
    ```bash
    git switch --orphan main
    git commit --allow-empty -m "chore: initial commit"
    git push -u origin main
    git switch chore/bootstrap
    git rebase --onto main --root   # sinon GitHub refuse la PR (historiques sans ancêtre commun)
    git push -u origin chore/bootstrap
    ```
    Puis ouvrir la PR `chore/bootstrap` → `main` et la merger.
3. Protéger `main` : Settings > Branches > Add branch ruleset (ou « Branch protection rule ») sur `main` :
    - Require a pull request before merging (approvals : 0 suffit en solo) ;
    - Require status checks to pass : `lint`, `types`, `tests`, `bundle-budget`, `audit`, `gitleaks`, `image`, `trivy` (voir « CI » plus bas) ;
    - Block force pushes, restrict deletions ;
    - cocher « Do not allow bypassing » (inclut les admins) pour que le push direct soit refusé aussi pour Alex.
4. Vérifier : `git push origin main` depuis un clone doit être refusé.

Note : la protection par ruleset sur un dépôt privé exige GitHub Pro/Team ; sinon, passer le dépôt en public (aucun secret dans l'historique) ou utiliser le plan adéquat.

## CI (GitHub Actions)

Workflow `.github/workflows/ci.yml` (déclenché sur PR vers `develop` ou `main`, push sur `main`, tous les lundis et à la main). Chaque job est un check ; leurs noms sont ceux des rulesets `develop` et `main` :

| Check           | Contenu                                                                                                                                                                                                                              |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `lint`          | Pint (`composer lint:check`), Vite+ (`pnpm check`)                                                                                                                                                                                   |
| `types`         | Larastan niveau 9, `tsc` (`pnpm types:check`), types générés à jour (`composer types:fresh`)                                                                                                                                         |
| `tests`         | Pest sur **PostgreSQL 19** (base `app_mariage_test`) et **SeaweedFS** (bucket `app-mariage-local-test`) démarrés depuis `compose.yaml` ; le test S3 est **requis** (`S3_REQUIRED=true`, ADR 006)                                     |
| `browser`       | Tests en vrai navigateur (`composer test:browser`, `pest-plugin-browser` + Chromium sans tête, SQLite en mémoire) ; tourne **seulement à la release** (PR vers `main`, push sur `main`, cron, lancement manuel), jamais sur une PR ni un push vers `develop` ; pas un check requis des rulesets. En dev : `composer test:browser` en local |
| `bundle-budget` | `pnpm build` puis `pnpm budget:check` : poids gzip des entrées Vite contre `bundle-budget.json`                                                                                                                                      |
| `audit`         | `composer audit --locked`, `pnpm audit`                                                                                                                                                                                              |
| `gitleaks`      | binaire officiel (version et SHA-256 épinglés) sur tout l'historique git                                                                                                                                                             |
| `image`         | build de l'image prod (Buildx, cache GitHub)                                                                                                                                                                                         |
| `trivy`         | Trivy (binaire épinglé) sur l'image prod : échec sur CRITICAL et HIGH ayant un correctif ; exceptions justifiées dans `.trivyignore`                                                                                                 |

- **CI sélective (tâche 6c)** : sur une PR vers `develop` seulement, le job `changes` (sans setup, `git diff` du commit de merge contre son premier parent, script `.github/scripts/changes.sh`) décide quels jobs tournent ; les autres sont **sautés** par `if:` au niveau du job (statut « skipped », accepté par les checks requis des rulesets ; jamais de filtre `paths`, qui laisserait la PR en attente). Toujours tout : PR vers `main`, push sur `main` et sur `develop` (attrape les combinaisons de PR qui sautent des jobs différents ; sans annulation des runs en cours), cron du lundi, `workflow_dispatch`, toute modification de `.github/`, tout fichier non listé, diff vide ou échec de `changes` (les jobs tournent alors). `gitleaks`, `audit`, `pr-title` ne sont jamais sautés. Carte des zones (premier motif qui correspond) :

    | Fichiers modifiés                                                                                                | Jobs lancés (en plus de `gitleaks`, `audit`) |
    | ---------------------------------------------------------------------------------------------------------------- | -------------------------------------------- |
    | `README.md`, `CLAUDE.md`, `CHANGELOG.md`, `docs/`, `.ai/`, `renovate.json`, `release-please-*`                   | `lint` (oxfmt formate `.md`, `.json`)        |
    | `Makefile`, `.gitleaksignore`                                                                                    | aucun                                        |
    | `Dockerfile`, `.dockerignore`, `.trivyignore`                                                                    | `image`, `trivy`                             |
    | `docker/`, `compose*.yaml`                                                                                       | `lint`, `image`, `trivy`, `tests`            |
    | `database/`, `tests/`, `phpunit.xml`, `phpstan.neon`, `pint.json`, `artisan`, `.env*.example`                    | `lint`, `types`, `tests`                     |
    | `resources/views/` (Tailwind scanne les vues)                                                                    | `tests`, `bundle-budget`                     |
    | `app/`, `bootstrap/`, `config/`, `lang/`, `routes/`, `public/`                                                   | `lint`, `types`, `tests`, `bundle-budget`    |
    | `resources/` (hors vues), `vite.config.ts`, `tsconfig.json`, `components.json`, `bundle-budget.json`, `scripts/` | `lint`, `types`, `tests`, `bundle-budget`    |
    | `composer.*`, `package.json`, `pnpm-*`, `.npmrc`, `.github/`, tout fichier inconnu (autre `.md` racine compris)  | tout, `image` et `trivy` compris             |

    Un `.md` hors de la liste suit la zone de son dossier (`tests/x.md` = zone `tests/`). Le diff utilise `--no-renames` : un fichier déplacé compte pour son ancien et son nouveau chemin.

    Pourquoi `tests` tourne presque toujours : les tests PHP lisent `resources/js` (isolation des entrées, i18n, schéma des blocs, `public/build` issu du front), `resources/css`, `resources/views`, `lang/`, `config/`, `app/`, `docker/entrypoint.sh`, `vite.config.ts`, `package.json`, `bundle-budget.json` et lancent `scripts/generate-block-schemas.mjs` (relevé : `grep -rE "base_path|resource_path|lang_path|public_path|file_get_contents|glob" tests/`). `bundle-budget` suit aussi `app/`, `routes/` et `config/` : Wayfinder et les types laravel-data y puisent les fichiers générés que le front importe. Le gros du gain vient de `image` et `trivy` (chemin le plus long) et des PR de docs. Un nouveau dossier ou un nouveau fichier racine est « inconnu » donc lance tout : l'ajouter à la carte si on veut le sauter. Essai local : `printf 'app/x.php\n' | .github/scripts/changes.sh` ; test de la carte (lancé par le job `changes`) : `.github/scripts/changes.test.sh` (à compléter à chaque ligne ajoutée à la carte).

- **Tests navigateur (tâche 24c)** : `tests/Browser/` (Pest, `pest-plugin-browser` 5.3.0 + paquet npm `playwright` 1.65.2, dev seulement, versions exactes). Hors de `php artisan test` (suites `Unit`, `Arch`, `Feature` seulement) : `composer test:browser` ou `vendor/bin/pest tests/Browser`. Prérequis une fois par poste : `pnpm build` puis `pnpm exec playwright install chromium-headless-shell` (télécharge le seul navigateur dans le cache de l'utilisateur ; les scripts npm restent désactivés, `allowBuilds` vide). Le serveur HTTP du test tourne dans le processus Pest, sur l'hôte du back-office (`pest()->browser()->withHost(config('hosts.app'))`) ; l'utilisateur se connecte par `$this->actingAs()`. Captures d'un échec dans `tests/Browser/Screenshots/` (ignoré par git ; la CI les publie en artefact 3 jours). Mise à jour : `playwright` et le plugin suivent Renovate ; le plugin exige une version minimale de `playwright`, et l'installation du navigateur doit être refaite après chaque mise à jour de `playwright`.
- Aucun secret : les identifiants de la CI sont les valeurs fictives de `.env.docker.example`. Permissions `contents: read`, actions épinglées par SHA, pas de `pull_request_target`.
- Relancer sans PR : `gh workflow run ci.yml --ref <branche>` (le workflow doit exister sur la branche par défaut, `develop`).
- Budget de poids : seuils dans `bundle-budget.json` (en kB gzip) : entrée seule, total (statiques et dynamiques, pages comprises), page la plus lourde, CSS. Les trois entrées (`app.tsx`, `guest.tsx`, `admin.tsx`) y sont déclarées, aucune optionnelle ; `requirePages` fait échouer une entrée dont aucune page n'est mesurée. Seuils mesurés (tâche 12) avec environ 10 % de marge ; le plancher des entrées légères (React et Inertia) est d'environ 112 kB gzip. Relever un seuil se justifie dans la PR.
- Dépendances (S18) : versions exactes (le job `lint` refuse toute contrainte `^`, `~`, etc. : `pnpm versions:check`). pnpm 12 ne lit plus `ignore-scripts` ni `save-exact` dans `.npmrc` : `saveExact`, `ignoreScripts` et `strictDepBuilds` sont dans `pnpm-workspace.yaml`, avec la liste blanche des scripts d'installation (`allowBuilds`, vide). Composer : `composer require` écrit un `^`, à corriger à la main (le contrôle échouera sinon). Renovate (`renovate.json`) propose les mises à jour (regroupées, digests, pnpm en deux endroits, pas d'automerge) ; Dependabot (fichier) n'est pas utilisé. **À activer par Alex** : les alertes de sécurité Dependabot du dépôt.
- Test sur le **vrai worker** (S6, `tests/Feature/Tenancy/OctaneWorkerTest.php`) : il démarre `octane:start --server=frankenphp --workers=1` sur un port libre de 127.0.0.1 (jamais le 8443 de la pile Docker ; base SQLite, `storage` et Caddy jetables) et envoie des requêtes de deux mariages au même worker. Il cherche `frankenphp` dans le `PATH` puis à la racine du dépôt, et est sauté sans binaire, sauf si `FRANKENPHP_REQUIRED=true` (posé par le job `tests`). La CI y installe le binaire officiel **1.14.0** (même version de FrankenPHP que l'image du Dockerfile ; Renovate les met à jour dans une seule PR « frankenphp »), SHA-256 épinglé et vérifié comme celui de gitleaks et de Trivy ; pas de job supplémentaire, donc pas de check à rendre obligatoire. **PHP** : ce binaire statique embarque **PHP 8.6**, l'image du Dockerfile et `setup-php` sont en **8.5** (il n'existe pas de binaire statique en 8.5). Sans conséquence pour ce que le test prouve (cycle de vie du worker : contexte, réinitialisation entre requêtes, flux), qui ne dépend pas de la version de PHP ; le code applicatif est exercé en PHP 8.5 par le reste de la suite et, avec `make test`, par le binaire de l'image (PHP 8.5, `FRANKENPHP_REQUIRED=true` posé). Mise à jour du SHA-256 : `gh api repos/php/frankenphp/releases/tags/v<version> --jq '.assets[] | .name + " " + .digest'` (provenance, optionnel : `gh attestation verify <fichier> --repo php/frankenphp`). Si le test devient rouge après un arrêt brutal du lanceur, un `frankenphp` de test peut rester actif : `pkill -f octane-test-`.
- Cron hebdomadaire : GitHub le désactive après 60 jours sans activité (réactiver à la main) ; un cron rouge n'avertit que par courriel.
- Mise à jour de gitleaks ou Trivy (binaires téléchargés par la CI) :
    1. attendre au moins 3 jours après la publication (`minimumReleaseAge`) et lire les advisories du projet ;
    2. vérifier que la release est immuable (`gh api repos/<propriétaire>/<dépôt>/releases/tags/<tag> --jq .immutable` doit répondre `true` ; Trivy l'est, gitleaks non) ;
    3. changer la version **et** le SHA-256 dans `ci.yml` (`gh api repos/<propriétaire>/<dépôt>/releases/tags/<tag> --jq '.assets[] | .name + " " + .digest'`) ; ce digest vient de la même release, il ne protège pas d'une release malveillante (cas de Trivy 0.69.4 en mars 2026) ;
    4. pour Trivy, vérifier la signature une fois, à la main : télécharger l'archive et son bundle `.sigstore.json` depuis la release, puis `cosign verify-blob --bundle <fichier>.sigstore.json --certificate-identity-regexp '^https://github.com/aquasecurity/trivy/' --certificate-oidc-issuer https://token.actions.githubusercontent.com <archive>` (identité exacte à relire dans la doc de Trivy avant usage) ;
    5. autres épingles manuelles (Renovate ne les voit pas) : l'image BuildKit (`driver-opts` de `setup-buildx-action`) et le frontend `# syntax=` du Dockerfile.

## Branches et releases (tâche 6b)

Git flow allégé, **Conventional Commits** et **release-please**. `main` = production, `develop` = intégration (branche par défaut).

```
chore/x ─ PR, squash ─▶ develop ─ « Prepare release » ─▶ release/2026-12-10 ─ PR, merge commit ─▶ main ──▶ tag vX.Y.Z + GitHub Release
                           ▲                               (CHANGELOG + version                      │
                           │                                déjà dedans)                              │
                           └───────────── PR « chore: back-merge main into develop », merge commit ◀──┘
hotfix/x (depuis main) ─ « Prepare release » (entrée hotfix_branch) ─ PR, merge commit ─▶ main ─▶ tag + rapatriement
```

| Branche   | Rôle                            | Reçoit                                                                     | Méthode de merge                     |
| --------- | ------------------------------- | -------------------------------------------------------------------------- | ------------------------------------ |
| `develop` | intégration, branche par défaut | PR de tâche (`chore/…`, `feat/…`, `infra/…`), Renovate, PR de rapatriement | squash (rapatriement : merge commit) |
| `main`    | production                      | PR `release/*` ou `hotfix/*` uniquement                                    | **merge commit**                     |

Les rulesets `develop` et `main` exigent : PR, commits signés, checks verts, branche à jour. Les messages de squash et de merge sont **le titre de la PR, corps vide** : seul le titre compte pour le changelog.

### Titres de PR

`type(scope)?: description`, 100 caractères max, **sans `@` (sauf `@scope/paquet`), `[`, `]`, `<`, `>`, `&` ni accent grave dans la description** (le titre finit dans le changelog et les notes de la Release), vérifié par le check **`pr-title`** (`pr-title.yml`). Types : `feat`, `fix`, `docs`, `test`, `ci`, `style`, `chore`, `refactor`, `perf`, `build`, `revert`. `feat!: …` signale un changement cassant (le corps étant vide, `BREAKING CHANGE:` et `Release-As:` en pied de message ne sont pas utilisables). Le titre par défaut du bouton Revert de GitHub (`Revert "feat: …"`) est accepté, mais n'entre pas dans le changelog : écrire `revert: …` pour qu'il y figure. Le check **`main-source`** (`main-source.yml`) refuse toute PR vers `main` qui ne vient pas d'une branche `release/*`, `hotfix/*` (ou `release-please--branches--main`) de ce dépôt ; pour une PR vers `develop`, il réussit toujours.

### Déroulé d'une release : 2 merges pour Alex

1. **Lancer** : Actions > « Prepare release » > Run workflow, branche `develop` (ou `gh workflow run prepare-release.yml --ref develop`). Le workflow crée `release/<date>` depuis `develop`, lance release-please sur cette branche (version SemVer 0.x dans `.release-please-manifest.json`, `CHANGELOG.md`), **vérifie** sa PR interne (même dépôt, branche attendue, auteur = l'App, une seule candidate) vérifie aussi que cette PR ne modifie **que** `CHANGELOG.md` et `.release-please-manifest.json` (la branche interne de release-please n'est couverte par aucun ruleset : un commit poussé dessus par un autre acteur est refusé, la PR interne est fermée), puis la fusionne dans la branche de release sur son SHA vérifié, et ouvre la PR `chore: release 0.x.y` vers `main`. Il refuse de partir si une PR du dépôt vers `main` est déjà ouverte, si le rapatriement précédent n'est pas fait (le message dit s'il faut fusionner une PR ouverte ou relancer le workflow `Release` à la main), ou s'il n'y a rien de visible à publier. En cas d'échec en cours de route, le workflow ferme la PR interne et supprime sa branche, et supprime `release/<date>` s'il l'a créée (jamais une branche `hotfix/*`), y compris quand le run est annulé ou dépasse son délai : rien à nettoyer à la main (voir « Reprise »).
2. **Fenêtre de release : ne rien fusionner dans `develop` entre le lancement de « Prepare release » et la fusion du rapatriement.** release-please repart du tag de la dernière release ; un commit fusionné dans `develop` pendant la fenêtre a une date antérieure au commit de fusion de la release : il serait absent de la release en cours **et** ignoré de la suivante (ni changelog, ni numéro de version). Garde-fou : si `develop` a avancé, le check `main-source` de la PR de release affiche un avertissement (il reste vert). Dans ce cas : fermer la PR, supprimer `release/<date>`, relancer « Prepare release ».
3. **Merge 1** : attendre les checks de la PR de release, **relire le diff de `CHANGELOG.md` et `.release-please-manifest.json`** (chaque ligne vient d'un titre de PR : liens, `@mentions`) **et vérifier que les commits de la PR se limitent aux squashes de `develop` plus « chore: release »** (ce dernier ne touche que les deux fichiers de release : `CHANGELOG.md` et `.release-please-manifest.json`), **relancer le check `main-source` (Re-run) juste avant de merger** (l'avertissement « develop a avancé » est un instantané, périmé si `develop` a bougé depuis l'ouverture de la PR), puis « Merge commit ». Si `main` a bougé entre-temps (hotfix) : fermer la PR et relancer (la branche `release/**` refuse « Update branch » une fois son ruleset appliqué).
4. Automatique (`release.yml`, au push sur `main`) : tag `vX.Y.Z` et GitHub Release (notes = section du changelog ; si le tag existe sans Release après un échec partiel, la Release est créée), puis PR `chore: back-merge main into develop` (depuis une branche `backmerge/…` posée sur `main`).
5. **Merge 2** : la PR de rapatriement, en « Merge commit » (jamais squash), checks verts (« Update branch » si `develop` a bougé entre-temps). **Si elle a été fusionnée en squash par erreur** : `main` reste en avance et « Prepare release » refuse de partir. Sortie : Actions > « Release » > Run workflow (branche `main`) rouvre une PR de rapatriement neuve, à fusionner en merge commit. Même procédure si la PR de rapatriement a été fermée.

**Pourquoi release-please tourne sur la branche de release et non sur `main`.** Le flux natif (release-please sur `main`) donne **3 merges** : la PR de release vers `main`, puis la PR propre à release-please (changelog), puis le rapatriement. En lançant release-please sur `release/<date>`, le changelog et la version arrivent dans la PR unique vers `main` : 2 merges. Contrepartie : le tag et la Release ne sont plus créés par release-please (qui exige une PR dont la branche s'appelle `release-please--branches--…`) mais par `release.yml`. Le code de release-please (v17.11.2 et le `dist` de l'action épinglée) a été lu, le flux n'a **pas** pu être exécuté de bout en bout sans l'App : le premier lancement réel est le test. Repli en cas de problème : release-please natif sur `main` (le check `main-source` accepte déjà sa branche).

### Reprise

| Situation                                                              | Que faire                                                                                                                                                                                                                                       |
| ---------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CI rouge sur la PR de release (défaut réel dans `develop`)             | Corriger dans `develop` (PR de tâche), fermer la PR de release, supprimer la branche `release/<date>`, relancer « Prepare release » : la nouvelle branche part de `develop` corrigé.                                                            |
| `develop` a avancé après le lancement (avertissement de `main-source`) | Même procédure : fermer, supprimer la branche, relancer, sinon le commit manque à la release et à la suivante.                                                                                                                                  |
| `main` a avancé (hotfix publié entre-temps)                            | Même procédure (pas de « Update branch » sur `release/*`).                                                                                                                                                                                      |
| « Prepare release » échoue pendant la fusion interne                   | Le workflow ferme la PR interne et supprime ses branches. Lire l'erreur (PR refusée : fichier inattendu, auteur, branche ; ou « Repository rule violations » : voir étape 9 de la procédure), puis relancer.                                    |
| Run annulé à la main ou arrêté par le délai                            | Le nettoyage tourne aussi sur annulation. Si une branche `release/<date>` ou `release-please--branches--release/<date>` reste (nettoyage lui-même échoué) : la supprimer à la main, puis relancer. Une branche `hotfix/*` n'est jamais touchée. |
| Rapatriement fusionné en squash, ou PR de rapatriement fermée          | Actions > « Release » > Run workflow (branche `main`) : rouvre une PR de rapatriement, à fusionner en **merge commit**.                                                                                                                         |
| Tag créé mais pas de Release (échec partiel)                           | Relancer le job `release` : la Release est créée pour le tag existant.                                                                                                                                                                          |

### Hotfix

1. `git switch -c hotfix/<nom> origin/main`, corriger, tester, commit **signé** au format `fix: …` (c'est le message du commit, pas un titre de PR, que release-please lit ici ; mêmes règles de caractères que `pr-title`), pousser la branche.
2. Actions > « Prepare release » > Run workflow, branche `develop` (ou `main`), entrée `hotfix_branch` = `hotfix/<nom>`. Le workflow vérifie que la branche part du `main` actuel, calcule la version de correctif (0.x.y+1), met le changelog dedans et ouvre la PR `hotfix/<nom>` → `main`. Un hotfix en `chore:`/`docs:` donne « Nothing to release » : la branche `hotfix/*` n'est jamais supprimée par le workflow.
3. **Merge 1** (merge commit, après relecture du diff du changelog), puis tag, Release et PR de rapatriement automatiques, **Merge 2** : la correction (et le changelog) arrive dans `develop`. **Conflit possible** : si `develop` a modifié les mêmes lignes (ou `CHANGELOG.md`), « Update branch » ne résout rien : résoudre à la main sur la branche `backmerge/…` (merge de `develop` dans cette branche, puis push), puis fusionner en merge commit.

### Versions

SemVer **0.x** : `fix:` → patch, `feat:` → minor, `feat!:` → **minor** aussi (`bump-minor-pre-major`). Sections du changelog (en anglais) : Features, Bug Fixes, Performance, Reverts, Refactoring ; `docs`, `test`, `ci`, `build`, `style`, `chore` n'y figurent pas, donc ne déclenchent pas de release. Renovate : `fix(deps)` pour les dépendances de production (elles figurent au changelog), `chore(deps)` pour le reste.

**Première release.** Manifeste à `0.0.0`, `bootstrap-sha` = `171c12b` (pointe de `main` et `develop` quand le modèle a changé : le changelog ne reprend pas l'historique des tâches 1 à 6) et **`initial-version` = `0.1.0`**. Sans `initial-version`, release-please donne **1.0.0** à une première release, quel que soit le contenu (le manifeste `0.0.0` n'est pas une release ; `initialReleaseVersion()` rend `initial-version` ou 1.0.0, relu dans le code de release-please et dans le `dist` de l'action épinglée). La première release sera donc **0.1.0**, même si elle ne contient que des `fix:`. Ensuite : `fix:` → patch, `feat:` → minor. Passer en 1.0.0 : ajouter `"release-as": "1.0.0"` à `release-please-config.json` par une PR de tâche, publier, puis retirer la ligne.

`release-type: simple` : pas de publication de paquet ; `node` et `php` éditeraient `package.json` ou `composer.json` (pas de `version` utile) et les lockfiles. `simple` ne touche que `CHANGELOG.md` et `.release-please-manifest.json` (il ne crée pas `version.txt` ; la version publiée est lue dans le manifeste). **Image Docker sur GHCR à chaque tag et retour arrière par tag : tâche 10** (déploiement) ; la release publiée ici ne contient aucun artefact.

### À faire par Alex : GitHub App, environnement `release`, secrets

À faire avant le premier « Prepare release » (sans cela, les workflows `Prepare release` et `Release` échouent avec un message explicite ; ils ne se replient jamais sur le `GITHUB_TOKEN`). Rien n'est créé par la PR.

**Étape 0 : Alex relit en entier la PR #7 (tout ce qui est sous `.github/` : workflows et rulesets) puis la merge dans `develop`** (squash). Les workflows, les checks `pr-title` et `main-source` et les rulesets en dépendent : les étapes 1 à 7 peuvent se faire avant ou après, les étapes 8 à 13 viennent après.

1. **Créer l'App** : https://github.com/settings/apps/new (compte `alex-mottier`).
    - Nom : `app-mariage-release` (suffixe si pris). Homepage : l'URL du dépôt. Webhook : décocher « Active ».
    - Permissions du dépôt, **et seulement celles-ci** : `Contents: Read and write`, `Pull requests: Read and write`, `Metadata: Read-only`. Pas `Issues` (release-please tourne sans étiquettes), pas `Workflows`, pas `Checks`/`Statuses`, aucune permission d'organisation ni de compte.
    - « Where can this GitHub App be installed? » : **Only on this account**.
2. **Générer la clé privée** (« Private keys » > « Generate a private key » : un `.pem` est téléchargé) et relever le **Client ID** (`Iv…`). Ne **pas** générer de client secret (inutile).
3. **Installer l'App sur ce seul dépôt** : « Install App » > `alex-mottier` > **Only select repositories** > `app-mariage`.
4. **Créer l'environnement `release`** : Settings > Environments > New environment > `release`. « Deployment branches and tags » > **Selected branches and tags** > ajouter **`main`** et **`develop`** pour la première release. Pas de relecteur requis (sans effet contre un agent qui détient le jeton d'Alex ; utile seulement contre un autre acteur, comme Renovate : facultatif). Justification de `develop` : « Prepare release » se lance depuis `develop` tant que `main` n'a pas le workflow, c'est-à-dire avant la première release ; l'interface liste d'ailleurs les workflows de la branche par défaut. `release.yml` tourne sur `main`. Aucune autre branche, aucune PR (`refs/pull/…`), aucun tag ne peut lire les secrets. **Après la première release : restreindre à `main` seule** (étape 12) : `develop` est la branche par défaut, donc un futur workflow `pull_request_target`, `issue_comment` ou `schedule` y tournerait avec `GITHUB_REF=develop` et pourrait y obtenir la clé.
5. **Ajouter les secrets à l'environnement, pas au dépôt** (depuis le dossier du dépôt ; saisir le Client ID quand `gh` le demande) :
    - `gh secret set RELEASE_APP_CLIENT_ID --env release`
    - `gh secret set RELEASE_APP_PRIVATE_KEY --env release < ~/Downloads/<nom>.private-key.pem`
    - contrôle : `gh secret list --env release` montre les deux ; `gh secret list` (niveau dépôt) ne doit montrer **aucun** des deux.
6. **Détruire le `.pem`** juste après l'étape 5 : `rm` simple (sur macOS `rm -P` n'a aucun effet) ; vérifier la corbeille et qu'il n'est pas dans une sauvegarde Time Machine ; ne jamais le commiter.
7. **Rotation** : tous les ans et à la moindre suspicion : générer une nouvelle clé, `gh secret set RELEASE_APP_PRIVATE_KEY --env release < <nouveau>.pem`, supprimer l'ancienne clé dans la page de l'App, détruire le nouveau `.pem`. En cas de fuite avérée : supprimer la clé d'abord.
8. **Checks requis** : ajouter **`pr-title`** et **`main-source`** (source « GitHub Actions ») aux rulesets `develop` (id 28619728) et `main` (id 28588873), en plus des 8 existants (ils sont sélectionnables dès que PR #7 les a fait tourner).
9. **Rulesets de branches et de tags** (accord d'Alex requis ; fichiers dans `.github/rulesets/`, **non appliqués**). Relever l'**App ID** (`gh api /apps/<slug> --jq .id`) et le mettre dans `actor_id` des trois fichiers qui ont un bypass (`release-tags-creation`, `release-branches-guard`, `backmerge-branches-guard`), puis pour chaque fichier : `gh api -X POST repos/alex-mottier/app-mariage/rulesets --input .github/rulesets/<fichier>.json`.

    | Fichier                          | Cible          | Règles                                     | Bypass |
    | -------------------------------- | -------------- | ------------------------------------------ | ------ |
    | `release-tags-creation.json`     | `v*`           | création                                   | App    |
    | `release-tags-immutable.json`    | `v*`           | mise à jour, suppression, non-fast-forward | aucun  |
    | `release-branches-guard.json`    | `release/**`   | création, mise à jour, non-fast-forward    | App    |
    | `release-branches-signed.json`   | `release/**`   | commits signés                             | aucun  |
    | `backmerge-branches-guard.json`  | `backmerge/**` | création                                   | App    |
    | `backmerge-branches-signed.json` | `backmerge/**` | non-fast-forward, commits signés           | aucun  |
    | `hotfix-branches-signed.json`    | `hotfix/**`    | non-fast-forward, commits signés           | aucun  |

    Aucune règle de suppression (le réglage « supprimer la branche après merge » doit continuer à marcher). Les rulesets se cumulent : le bypass de l'App ne lève jamais « commits signés » ni l'immuabilité des tags. Conséquences : seule l'App crée `release/*` et `backmerge/*` ; personne d'autre qu'elle ne peut y pousser ou y fusionner sur `release/*` (donc pas de « Update branch » sur une PR de release : relancer le workflow) ; « Update branch » reste possible sur `backmerge/*` ; un commit de hotfix doit être signé. Pour un tag ou une branche exceptionnels à la main : désactiver temporairement le ruleset concerné.

    Ce que le flux suppose, vérifié autant que possible sans l'App : (a) l'App ne crée **aucun commit** sur une branche protégée par « commits signés » : elle crée des références (sans commit) et fait des fusions par l'API, dont le commit de squash est fait et signé par GitHub ; les commits que release-please crée par l'API Git sur sa branche interne (`release-please--branches--…`, hors de tous ces rulesets) sont absorbés par ce squash. Les sources trouvées indiquent aussi que GitHub marque « Verified » les commits créés par l'API avec un jeton d'installation, sans auteur ni committer personnalisé, mais ce n'est pas nécessaire ici. (b) **Non vérifié** : la fusion par l'API dans `release/*` doit passer la règle « mise à jour » grâce au bypass `Integration`. Si la première exécution échoue avec « Repository rule violations » : **d'abord vérifier que `actor_id` est bien l'App ID** (et non l'ID d'installation ; `gh api /apps/<slug> --jq .id`), c'est la cause la plus probable. Seulement ensuite, et **à titre temporaire**, retirer la règle `update` de `release-branches-guard.json` (le ruleset garde la création et le non-fast-forward). Ce repli n'est acceptable que parce que « Prepare release » refuse toute PR interne qui touche autre chose que les trois fichiers de release : sans cela, tout acteur ayant l'écriture pourrait pousser du code dans `release/*` (les signatures ne l'arrêtent pas). Remettre la règle dès que le bypass est confirmé.

10. **Releases immuables** : Settings > General > « Immutable releases » > activer (protège aussi les fichiers joints à une release, ce que le ruleset ne fait pas ; ne vaut que pour les releases publiées après l'activation).
11. **Réglages Actions** (relecture sécurité de la tâche 6, toujours ouverts) : Settings > Actions > General > exiger l'épinglage par SHA, limiter les actions autorisées à la liste **complète** utilisée par les workflows : `actions/checkout`, `actions/setup-node`, `docker/build-push-action`, `docker/setup-buildx-action`, `pnpm/action-setup`, `shivammathur/setup-php`, `googleapis/release-please-action`, `actions/create-github-app-token` (l'action locale `./.github/actions/setup` n'a pas besoin d'être listée ; Renovate bump ces actions, relire cette liste si une action est ajoutée), approuver les workflows de tous les contributeurs extérieurs.
12. **Première release** (premier vrai test du flux ; il faut que les étapes 1 à 11 soient faites). (a) Actions > « Prepare release » > Run workflow, branche `develop`. (b) **Merge 1** : relire le diff de `CHANGELOG.md`, relancer `main-source`, « Merge commit ». (c) Vérifier le tag `v0.1.0` et la Release, puis **Merge 2** : la PR de rapatriement, « Merge commit ». En cas d'erreur, voir « Reprise ». Si « Prepare release » répond « Nothing to release », aucun `feat:`/`fix:` n'est encore arrivé dans `develop` depuis `171c12b` : attendre une tâche de dev.
13. **Restreindre l'environnement à `main`**, après la première release **et** son rapatriement fusionné. Deux voies : (i) à la **deuxième release réelle**, la lancer depuis `main` (Use workflow from: `main` ; le workflow existe alors sur `main` et lit `develop` par l'API pour créer `release/<date>` : il fonctionne depuis les deux), constater qu'elle aboutit, puis retirer `develop` des branches de déploiement (Settings > Environments > `release`) ; ou (ii) tester tout de suite : un lancement depuis `main` crée une **vraie PR de release** (0.1.1 s'il y a un `fix:` visible, que l'on peut publier ou fermer en supprimant `release/<date>`), ou **échoue sans dommage** avec « Nothing to release » (rien de visible depuis la dernière release) ou « Back-merge pending » (rapatriement non fusionné). La voie (i) est la plus simple. Un vol de clé exige ensuite deux relectures d'Alex : la PR vers `develop`, puis la PR de release vers `main`. (La spec 6b dit « limité à `main` » : c'est l'état final ; `develop` n'est toléré que pour la première release.)

**Règle : tout changement sous `.github/` (workflows, rulesets, actions) est relu par Alex avant merge**, sans exception, y compris les PR de Renovate. C'est ce qui protège la clé de l'App : un workflow qui porte `environment: release` et arrive dans `develop` ou `main` peut la lire.

Signatures : les rulesets `develop` et `main` exigent des commits signés. Les commits de `develop` le sont (fusions et squash faits par GitHub, commits d'Alex signés) ; celui de la PR interne de release-please est un squash fait par GitHub. Un commit de hotfix doit être signé.
