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
| Sites invités               | https://`<slug>`.invites.localhost:8443 (ex. `demo`)                                           |
| Mailpit (e-mails)           | http://localhost:8025 (SMTP 1025)                                                              |
| Stockage S3 (console / API) | http://localhost:12535 / http://localhost:8333 (SeaweedFS, bucket privé `app-mariage-local`)   |
| PostgreSQL 19               | `localhost:5433` (base `app_mariage`, utilisateur `app`, mot de passe fictif de `.env.docker`) |

- **Ports** : 443, 80 et 5432 sont pris par Herd et Postgres Homebrew sur ce Mac ; HTTPS est donc sur **8443** et Postgres sur **5433**. Tout est dans `.env.docker` (`HTTPS_PORT`, `POSTGRES_HOST_PORT`...) : si Herd est coupé, mettre `HTTPS_PORT=443` et `APP_URL` en conséquence. Aucun nom d'hôte n'est en dur : `APP_HOST`, `ADMIN_HOST` et `GUEST_DOMAIN` (Caddyfile, Laravel et Compose les lisent là). `*.localhost` se résout vers 127.0.0.1 dans les navigateurs sans configuration.
- **Toujours actif** : tous les services sont en `restart: unless-stopped`. Ils redémarrent avec Docker Desktop (activer « Start Docker Desktop when you sign in »). Pas besoin de relancer `make up`.
- **HTTPS** : Caddy (dans FrankenPHP) signe avec sa CA locale. `make trust` copie `root.crt` depuis le conteneur et l'ajoute à votre trousseau de session (`security add-trusted-cert`, sans sudo, macOS demande confirmation) ; `make untrust` la retire. Firefox a son propre magasin : importer `docker/.local/caddy-root.crt`. Sans `make trust`, le navigateur affiche un avertissement ; avec curl : `curl --cacert docker/.local/caddy-root.crt https://app.mariage.localhost:8443/`.
- **Code monté** (cible `dev`) : `vendor` et `node_modules` vivent dans des volumes Docker (binaires Linux). Après une modification PHP, `make reload` (Octane garde le code en mémoire) ; après une modification front, `make build` ; après un changement de lockfile, `make deps`.
- **Cible prod** : `make up-prod` remplace app, worker et ssr par l'image autonome (sans montage, sans Composer ni pnpm, assets et SSR dans l'image, utilisateur non root, `APP_ENV=production` et `APP_DEBUG=false` imposés par `compose.prod.yaml`), comme en JD. Mêmes ports ; `make up` revient à la cible dev.
- **Vite de l'hôte** : `VITE_HOT_FILE` (dans `.env.docker`) pointe vers un fichier inexistant : un `composer dev` lancé sur l'hôte ne détourne jamais les assets du conteneur, qui sert toujours `/build/…`.
- **Fichier `.env` vide** : `make env` crée un `.env` vide s'il manque (point de montage du masque). Sur un clone neuf, `cp .env.example .env` l'écrase sans problème.
- **Job de test** : `make job-test` envoie un job (`app:queue-smoke-test`) et affiche la ligne de log émise par le conteneur `worker`.
- **Journaux** : `make logs` (ou `make logs s=worker`). Le proxy ne journalise jamais `/i/*`, ni les query strings, `Referer` ou cookies (S2). Rotation Docker : 5 fichiers de 10 Mo.
- **Secrets** : `.env.docker` est ignoré par git ; il ne contient que des valeurs de développement fictives. Le `.env` de Laravel n'est pas lu par Docker (masqué dans le conteneur).
- **Images** : épinglées par tag précis et digest (FrankenPHP 1.14.0 / PHP 8.5, Node 26 LTS, Postgres 19.0, Mailpit 1.34.1, Composer 2.11.3). Le stockage S3 local est **SeaweedFS 4.56** (image officielle `chrislusf/seaweedfs`, service `s3`) : MinIO n'a plus d'image officielle ni de correctifs (ADR 006). Les buckets `app-mariage-local` et `app-mariage-local-test` (tests) sont créés au démarrage et restent privés ; la télémétrie est coupée. `make test` et `make test-pg` exécutent le test de contrat `tests/Feature/Storage/S3StorageTest.php` contre ce service (bucket `-test`) ; il est sauté tout seul si le S3 est injoignable (Herd, poste sans la pile) sauf si `S3_REQUIRED=true` (`make test`, `make test-pg` et la CI, voir « CI »).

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

| Check           | Contenu                                                                                                                                                                                          |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `lint`          | Pint (`composer lint:check`), Vite+ (`pnpm check`)                                                                                                                                               |
| `types`         | Larastan niveau 9, `tsc` (`pnpm types:check`), types générés à jour (`composer types:fresh`)                                                                                                     |
| `tests`         | Pest sur **PostgreSQL 19** (base `app_mariage_test`) et **SeaweedFS** (bucket `app-mariage-local-test`) démarrés depuis `compose.yaml` ; le test S3 est **requis** (`S3_REQUIRED=true`, ADR 006) |
| `bundle-budget` | `pnpm build` puis `pnpm budget:check` : poids gzip des entrées Vite contre `bundle-budget.json`                                                                                                  |
| `audit`         | `composer audit --locked`, `pnpm audit`                                                                                                                                                          |
| `gitleaks`      | binaire officiel (version et SHA-256 épinglés) sur tout l'historique git                                                                                                                         |
| `image`         | build de l'image prod (Buildx, cache GitHub)                                                                                                                                                     |
| `trivy`         | Trivy (binaire épinglé) sur l'image prod : échec sur CRITICAL et HIGH ayant un correctif ; exceptions justifiées dans `.trivyignore`                                                             |

- Aucun secret : les identifiants de la CI sont les valeurs fictives de `.env.docker.example`. Permissions `contents: read`, actions épinglées par SHA, pas de `pull_request_target`.
- Relancer sans PR : `gh workflow run ci.yml --ref <branche>` (le workflow doit exister sur la branche par défaut, `develop`).
- Budget de poids : seuils dans `bundle-budget.json` (en kB gzip) : entrée seule, total (statiques et dynamiques, pages comprises), page la plus lourde, CSS. L'entrée invité `resources/js/guest.tsx` y est déjà déclarée (optionnelle) ; la tâche 12 la crée et fixe son vrai seuil.
- Dépendances (S18) : versions exactes (le job `lint` refuse toute contrainte `^`, `~`, etc. : `pnpm versions:check`). pnpm 12 ne lit plus `ignore-scripts` ni `save-exact` dans `.npmrc` : `saveExact`, `ignoreScripts` et `strictDepBuilds` sont dans `pnpm-workspace.yaml`, avec la liste blanche des scripts d'installation (`allowBuilds`, vide). Composer : `composer require` écrit un `^`, à corriger à la main (le contrôle échouera sinon). Renovate (`renovate.json`) propose les mises à jour (regroupées, digests, pnpm en deux endroits, pas d'automerge) ; Dependabot (fichier) n'est pas utilisé. **À activer par Alex** : les alertes de sécurité Dependabot du dépôt.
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

`type(scope)?: description`, 100 caractères max, vérifié par le check **`pr-title`** (`pr-title.yml`). Types : `feat`, `fix`, `docs`, `test`, `ci`, `style`, `chore`, `refactor`, `perf`, `build`, `revert`. `feat!: …` signale un changement cassant (le corps étant vide, `BREAKING CHANGE:` et `Release-As:` en pied de message ne sont pas utilisables). Le titre par défaut du bouton Revert de GitHub (`Revert "feat: …"`) est accepté, mais n'entre pas dans le changelog : écrire `revert: …` pour qu'il y figure. Le check **`main-source`** (`main-source.yml`) refuse toute PR vers `main` qui ne vient pas d'une branche `release/*`, `hotfix/*` (ou `release-please--branches--main`) de ce dépôt ; pour une PR vers `develop`, il réussit toujours.

### Déroulé d'une release : 2 merges pour Alex

1. **Lancer** : Actions > « Prepare release » > Run workflow, branche `develop` (ou `gh workflow run prepare-release.yml --ref develop`). Le workflow crée `release/<date>` depuis `develop`, lance release-please sur cette branche (version SemVer 0.x, `CHANGELOG.md`, `version.txt`), fusionne sa PR interne dans la branche de release (aucun ruleset ne la couvre) et ouvre la PR `chore: release 0.x.y` vers `main`. Il refuse de partir si une PR vers `main` est déjà ouverte, si le rapatriement précédent n'est pas fait, ou s'il n'y a rien de visible à publier.
2. **Merge 1** : attendre les checks de la PR de release, **relire le diff de `CHANGELOG.md` et `version.txt`** (chaque ligne vient d'un titre de PR, donc d'une saisie libre : liens, `@mentions`), puis « Merge commit ». Si GitHub signale la branche en retard : « Update branch » et attendre les checks.
3. Automatique (`release.yml`, au push sur `main`) : tag `vX.Y.Z` et GitHub Release (notes = section du changelog), puis PR `chore: back-merge main into develop` (depuis une branche `backmerge/…` posée sur `main`).
4. **Merge 2** : la PR de rapatriement, en « Merge commit », checks verts (« Update branch » si `develop` a bougé entre-temps).

**Pourquoi release-please tourne sur la branche de release et non sur `main`.** Le flux natif (release-please sur `main`) donne **3 merges** : la PR de release vers `main`, puis la PR propre à release-please (changelog), puis le rapatriement. En lançant release-please sur `release/<date>`, le changelog et la version arrivent dans la PR unique vers `main` : 2 merges. Contrepartie : le tag et la Release ne sont plus créés par release-please (qui exige une PR dont la branche s'appelle `release-please--branches--…`) mais par `release.yml`. Le code de release-please (v17.11.2) a été lu, le flux n'a **pas** pu être exécuté de bout en bout sans l'App : le premier lancement réel est le test. Repli en cas de problème : release-please natif sur `main` (le check `main-source` accepte déjà sa branche).

### Hotfix

1. `git switch -c hotfix/<nom> origin/main`, corriger, tester, commit **signé** au format `fix: …` (c'est le message du commit, pas un titre de PR, que release-please lit ici), pousser la branche.
2. Actions > « Prepare release » > Run workflow, branche `develop`, entrée `hotfix_branch` = `hotfix/<nom>`. Le workflow vérifie que la branche part du `main` actuel, calcule la version de correctif (0.x.y+1), met le changelog dedans et ouvre la PR `hotfix/<nom>` → `main`.
3. **Merge 1** (merge commit, après relecture du diff du changelog), puis tag, Release et PR de rapatriement automatiques, **Merge 2** : la correction (et le changelog) arrive dans `develop`.

### Versions

SemVer **0.x** : `fix:` → patch, `feat:` → minor, `feat!:` → **minor** aussi (`bump-minor-pre-major`). Sections du changelog (en anglais) : Features, Bug Fixes, Performance, Reverts, Refactoring ; `docs`, `test`, `ci`, `build`, `style`, `chore` n'y figurent pas, donc ne déclenchent pas de release. Renovate : `fix(deps)` pour les dépendances de production (elles figurent au changelog), `chore(deps)` pour le reste.

**Première release.** Manifeste à `0.0.0` et `bootstrap-sha` = `171c12b` (pointe de `main` et `develop` quand le modèle a changé) : le changelog ne reprend pas l'historique des tâches 1 à 6. Le premier `feat:` fusionné après ce commit donne **0.1.0** ; si seuls des `fix:` sont visibles, ce sera 0.0.1. Passer en 1.0.0 : ajouter `"release-as": "1.0.0"` à `release-please-config.json` par une PR de tâche, publier, puis retirer la ligne.

`release-type: simple` : pas de publication de paquet ; `node` et `php` éditeraient `package.json` ou `composer.json` (pas de `version` utile) et les lockfiles. `simple` ne touche que `CHANGELOG.md`, `version.txt` et `.release-please-manifest.json`. **Image Docker sur GHCR à chaque tag et retour arrière par tag : tâche 10** (déploiement) ; la release publiée ici ne contient aucun artefact.

### À faire par Alex : GitHub App, environnement `release`, secrets

À faire avant le premier « Prepare release » (sans cela, les workflows `Prepare release` et `Release` échouent avec un message explicite ; ils ne se replient jamais sur le `GITHUB_TOKEN`). Rien n'est créé par la PR.

1. **Créer l'App** : https://github.com/settings/apps/new (compte `alex-mottier`).
    - Nom : `app-mariage-release` (suffixe si pris). Homepage : l'URL du dépôt. Webhook : décocher « Active ».
    - Permissions du dépôt, **et seulement celles-ci** : `Contents: Read and write`, `Pull requests: Read and write`, `Metadata: Read-only`. Pas `Issues` (release-please tourne sans étiquettes), pas `Workflows`, pas `Checks`/`Statuses`, aucune permission d'organisation ni de compte.
    - « Where can this GitHub App be installed? » : **Only on this account**.
2. **Générer la clé privée** (« Private keys » > « Generate a private key » : un `.pem` est téléchargé) et relever le **Client ID** (`Iv…`). Ne **pas** générer de client secret (inutile).
3. **Installer l'App sur ce seul dépôt** : « Install App » > `alex-mottier` > **Only select repositories** > `app-mariage`.
4. **Créer l'environnement `release`** : Settings > Environments > New environment > `release`. « Deployment branches and tags » > **Selected branches and tags** > ajouter **`main`** et **`develop`**. Pas de relecteur requis (un clic de plus sans gain en solo : les deux branches autorisées sont protégées par les rulesets). Justification de `develop` : « Prepare release » se lance depuis `develop` (le workflow doit exister sur la branche choisie et `main` ne l'a qu'après la première release ; l'interface liste d'ailleurs les workflows de la branche par défaut). `release.yml` tourne sur `main`. Aucune autre branche, aucune PR (`refs/pull/…`), aucun tag ne peut lire les secrets : une branche de tâche qui modifierait un workflow ne les obtient pas, et pour ajouter un workflow volant la clé dans `develop` ou `main` il faut qu'Alex merge.
5. **Ajouter les secrets à l'environnement, pas au dépôt** (depuis le dossier du dépôt ; saisir le Client ID quand `gh` le demande) :
    - `gh secret set RELEASE_APP_CLIENT_ID --env release`
    - `gh secret set RELEASE_APP_PRIVATE_KEY --env release < ~/Downloads/<nom>.private-key.pem`
    - contrôle : `gh secret list --env release` montre les deux ; `gh secret list` (niveau dépôt) ne doit montrer **aucun** des deux.
6. **Détruire le `.pem`** juste après l'étape 5 : `rm` simple (sur macOS `rm -P` n'a aucun effet) ; vérifier la corbeille et qu'il n'est pas dans une sauvegarde Time Machine ; ne jamais le commiter.
7. **Rotation** : tous les ans et à la moindre suspicion : générer une nouvelle clé, `gh secret set RELEASE_APP_PRIVATE_KEY --env release < <nouveau>.pem`, supprimer l'ancienne clé dans la page de l'App, détruire le nouveau `.pem`. En cas de fuite avérée : supprimer la clé d'abord.
8. **Checks requis** : ajouter **`pr-title`** et **`main-source`** (source « GitHub Actions ») aux rulesets `develop` (id 28619728) et `main` (id 28588873), en plus des 8 existants (ils sont sélectionnables dès que PR #7 les a fait tourner).
9. **Tags** (accord d'Alex requis) : relever l'**App ID** (`gh api /apps/<slug> --jq .id`), le mettre dans `actor_id` de `.github/rulesets/release-tags-creation.json`, puis `gh api -X POST repos/alex-mottier/app-mariage/rulesets --input .github/rulesets/release-tags-creation.json` et la même commande avec `release-tags-immutable.json` (celui-là n'a aucun bypass : mise à jour, suppression et non-fast-forward interdites à tous, App comprise ; les rulesets se cumulent, le bypass du premier ne lève pas le second). Seule l'App peut alors créer un tag `v*` ; pour un tag exceptionnel à la main, désactiver temporairement le premier ruleset.
10. **Releases immuables** : Settings > General > « Immutable releases » > activer (protège aussi les fichiers joints à une release, ce que le ruleset ne fait pas ; ne vaut que pour les releases publiées après l'activation).
11. **Réglages Actions** (relecture sécurité de la tâche 6, toujours ouverts) : Settings > Actions > General > exiger l'épinglage par SHA, limiter les actions autorisées (ajouter `googleapis/release-please-action` et `actions/create-github-app-token`), approuver les workflows de tous les contributeurs extérieurs.

Signatures : le ruleset `main` exige des commits signés. Les commits de `develop` le sont (fusions et squash faits par GitHub, commits d'Alex signés) ; celui de la PR interne de release-please est un squash fait par GitHub. Un commit de hotfix doit être signé.
