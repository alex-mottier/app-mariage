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

Workflow `.github/workflows/ci.yml` (déclenché sur PR, push sur `main`, tous les lundis et à la main). Chaque job est un check ; leurs noms sont ceux du ruleset `main` :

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
- Relancer sans PR : `gh workflow run ci.yml --ref <branche>` (le workflow doit exister sur `main`).
- Budget de poids : seuils dans `bundle-budget.json` (en kB gzip) : entrée seule, total (statiques et dynamiques, pages comprises), page la plus lourde, CSS. L'entrée invité `resources/js/guest.tsx` y est déjà déclarée (optionnelle) ; la tâche 12 la crée et fixe son vrai seuil.
- Dépendances (S18) : versions exactes (le job `lint` refuse toute contrainte `^`, `~`, etc. : `pnpm versions:check`). pnpm 12 ne lit plus `ignore-scripts` ni `save-exact` dans `.npmrc` : `saveExact`, `ignoreScripts` et `strictDepBuilds` sont dans `pnpm-workspace.yaml`, avec la liste blanche des scripts d'installation (`allowBuilds`, vide). Composer : `composer require` écrit un `^`, à corriger à la main (le contrôle échouera sinon). Renovate (`renovate.json`) propose les mises à jour (regroupées, digests, pnpm en deux endroits, pas d'automerge) ; Dependabot (fichier) n'est pas utilisé. **À activer par Alex** : les alertes de sécurité Dependabot du dépôt.
- Cron hebdomadaire : GitHub le désactive après 60 jours sans activité (réactiver à la main) ; un cron rouge n'avertit que par courriel.
- Mise à jour de gitleaks ou Trivy (binaires téléchargés par la CI) :
    1. attendre au moins 3 jours après la publication (`minimumReleaseAge`) et lire les advisories du projet ;
    2. vérifier que la release est immuable (`gh api repos/<propriétaire>/<dépôt>/releases/tags/<tag> --jq .immutable` doit répondre `true` ; Trivy l'est, gitleaks non) ;
    3. changer la version **et** le SHA-256 dans `ci.yml` (`gh api repos/<propriétaire>/<dépôt>/releases/tags/<tag> --jq '.assets[] | .name + " " + .digest'`) ; ce digest vient de la même release, il ne protège pas d'une release malveillante (cas de Trivy 0.69.4 en mars 2026) ;
    4. pour Trivy, vérifier la signature une fois, à la main : télécharger l'archive et son bundle `.sigstore.json` depuis la release, puis `cosign verify-blob --bundle <fichier>.sigstore.json --certificate-identity-regexp '^https://github.com/aquasecurity/trivy/' --certificate-oidc-issuer https://token.actions.githubusercontent.com <archive>` (identité exacte à relire dans la doc de Trivy avant usage) ;
    5. autres épingles manuelles (Renovate ne les voit pas) : l'image BuildKit (`driver-opts` de `setup-buildx-action`) et le frontend `# syntax=` du Dockerfile.

## Releases (tâche 6b)

Flux : GitHub flow, **Conventional Commits** et **release-please**. Pas de branche `develop`, pas de branche de release.

1. Une branche par tâche, une PR vers `main`. Le titre de la PR suit `type(scope)?: description` (100 caractères max) ; le check **`pr-title`** (`.github/workflows/pr-title.yml`) le vérifie. Types : `feat`, `fix`, `docs`, `test`, `ci`, `style`, `chore`, plus `refactor`, `perf`, `build`, `revert`. `!` après le type signale un changement cassant (`feat!: …`).
2. Merge en **squash** : le titre de la PR devient le message du commit sur `main`. Le titre est donc la seule chose qui compte pour le changelog.
3. À chaque push sur `main`, le workflow `release-please.yml` ouvre ou met à jour **une PR de release** (`chore: release 0.1.0`) : `CHANGELOG.md`, `version.txt`, `.release-please-manifest.json`. Elle déclenche la CI et `pr-title` comme toute PR.
4. **Alex merge la PR de release quand il veut publier.** release-please crée alors le tag `vX.Y.Z` et la GitHub Release (notes = section du changelog). Tant qu'elle n'est pas mergée, les commits s'accumulent dans la PR.
5. Numéros de version (SemVer, **0.x** jusqu'à la première version stable) : `fix:` → patch, `feat:` → minor, `feat!:` ou `BREAKING CHANGE:` → **minor** aussi (`bump-minor-pre-major`) tant qu'on est en 0.x. Passer en 1.0.0 : un commit dont le message contient `Release-As: 1.0.0` (corps de la PR, repris par le squash). Sections du changelog (en anglais, comme les commits) : Features, Bug Fixes, Performance, Reverts, Refactoring ; `docs`, `test`, `ci`, `build`, `style`, `chore` n'apparaissent pas (une PR de release n'est ouverte que s'il y a au moins un commit visible).
6. `release-type: simple` : app Laravel et pnpm **sans publication de paquet**. Les types `node` et `php` mettent à jour `package.json` ou `composer.json`, qui n'ont pas de champ `version` utile ici (starter kit, `private`) et dont l'édition par un robot toucherait `pnpm-lock.yaml`. `simple` ne touche que `CHANGELOG.md` et `version.txt` (la version du déploiement, lisible par l'app plus tard).
7. **Retour arrière (tâche 10)** : l'image Docker sera publiée sur GHCR à chaque tag `vX.Y.Z` (tâche 10, déploiement) ; revenir en arrière = redéployer le tag précédent (`infra.md`). Pas encore d'image ni de déploiement à ce stade.

Autres points :

- Renovate ouvre ses PR en `chore(deps): …` (`semanticCommits`), donc elles passent `pr-title` et ne déclenchent pas de release.
- La PR de release est ouverte par une **GitHub App**, pas par le `GITHUB_TOKEN` : une PR créée avec ce dernier ne déclenche pas la CI, donc ne pourrait jamais passer les checks requis. Les actions `actions/create-github-app-token` et `googleapis/release-please-action` sont épinglées par SHA et suivies par Renovate (groupe `github actions`).
- **Sans les secrets, le workflow `Release` échoue** avec un message explicite (aucun repli sur le `GITHUB_TOKEN`).
- Commits de la PR de release : release-please les crée par l'API REST Git (`git.createCommit`) sans auteur ni committer imposés, donc GitHub les signe au nom de l'App (« Verified »). Lecture du code, **à confirmer sur la première PR de release** : `gh api repos/alex-mottier/app-mariage/commits/<sha> --jq .commit.verification` doit donner `verified: true`. Dans tous les cas, le ruleset exige des commits signés **sur `main`** : le squash fait par GitHub à la fusion est signé par GitHub.
- Le tag est créé par l'App (API des releases). Pour le protéger : `.github/rulesets/protect-release-tags.json` (voir ci-dessous).

### À faire par Alex : GitHub App de release et secrets

Avant de merger la PR de la tâche 6b (sinon le workflow `Release` est rouge sur `main` jusqu'à l'étape 4).

1. **Créer l'App** : https://github.com/settings/apps/new (compte personnel `alex-mottier`).
    - Nom : `app-mariage-release` (unique sur GitHub ; ajouter un suffixe si pris). Homepage : l'URL du dépôt.
    - Webhook : **décocher « Active »** (aucun webhook).
    - Permissions du dépôt, **et seulement celles-ci** : `Contents: Read and write`, `Pull requests: Read and write`, `Metadata: Read-only` (obligatoire, ajoutée d'office). Rien d'autre. Si le premier run échoue sur les labels `autorelease: …` avec une erreur 403, ajouter `Issues: Read and write` (mise à jour de l'App, acceptée par l'installation) ; sinon ne pas l'ajouter.
    - « Where can this GitHub App be installed? » : **Only on this account**.
2. **Générer la clé privée** : page de l'App, « Private keys » > « Generate a private key » : un fichier `.pem` est téléchargé. Noter aussi le **Client ID** (`Iv…`, en haut de la page de l'App).
3. **Installer l'App sur ce seul dépôt** : « Install App » > compte `alex-mottier` > **Only select repositories** > `app-mariage`. Pas « All repositories ».
4. **Ajouter les secrets** (Settings > Secrets and variables > Actions > New repository secret, ou `gh secret set` depuis le dossier du dépôt) :
    - `RELEASE_APP_CLIENT_ID` = le Client ID ;
    - `RELEASE_APP_PRIVATE_KEY` = le contenu complet du `.pem` (`gh secret set RELEASE_APP_PRIVATE_KEY < ~/Downloads/app-mariage-release.<date>.private-key.pem`).
5. **Détruire le `.pem`** local une fois le secret enregistré (`rm -P`), ne jamais le commiter. En cas de fuite : supprimer la clé dans la page de l'App, en générer une autre.
6. **Ajouter `pr-title` aux checks requis** du ruleset `main` (id 28588873) une fois le workflow présent sur `main` (le check n'existe pas avant son premier run). La PR de release a besoin des 9 checks, comme les autres.
7. **Protéger les tags** (accord d'Alex requis) : relever l'**App ID** numérique (page de l'App, ou `gh api /apps/<slug> --jq .id`), le mettre dans `actor_id` de `.github/rulesets/protect-release-tags.json`, puis `gh api -X POST repos/alex-mottier/app-mariage/rulesets --input .github/rulesets/protect-release-tags.json`. Le ruleset interdit à tous (administrateurs compris) de créer, déplacer ou supprimer un tag `v*`, **sauf l'App** (bypass). Limite : un bypass vaut pour les quatre règles ; l'App pourrait donc aussi réécrire un tag (elle ne le fait pas : release-please ne crée que des tags neufs). Pour un tag exceptionnel fait à la main, désactiver le ruleset le temps de l'opération.
