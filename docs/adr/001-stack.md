# ADR 001 : Stack technique

- Statut : accepté
- Date : 2026-12-02
- Source : `plan.md` (vault, section « Stack et justification »)

## Contexte

Produit solo développé avec des agents, hébergé en Suisse, avec un site invité rendu côté serveur et un éditeur de blocs (Puck, React). Il faut peu de pièces mobiles et des garde-fous forts (types, tests d'architecture).

## Décision

- **Back** : Laravel, PHP 8.4+, **Octane + FrankenPHP en mode worker**.
- **Liaison** : **Inertia**, un seul monolithe (pas d'API publique en phase 1).
- **Front** : React + TypeScript, Tailwind 4, shadcn/ui (starter kit officiel Laravel React).
- **Base** : PostgreSQL 19 (décision d'Alex du 2026-12-02, qui remplace la 17 du plan ; image `postgres:19.0`). **Queues** : driver `database`, pas de Redis en phase 1.
- **Fichiers** : stockage S3 privé (SeaweedFS en local, voir l'ADR 006 ; MinIO n'est plus maintenu).
- **Qualité** : Pest 5 (tests, archi), Larastan niveau 9, Pint, **Vite+ (`vp check` = oxlint + oxfmt)** en équivalent d'ESLint et Prettier, `tsc`, `composer audit` et `pnpm audit`, gitleaks (historique complet), Trivy (image prod), Renovate, le tout en CI GitHub Actions (tâche 6, voir README « CI »), releases par release-please (tâche 6b, voir plus bas).
- Éditeur Puck, types PHP vers TS (laravel-data, Wayfinder) : voir le plan et l'ADR 005 (Puck comme éditeur, blocs définis en Zod, rendu invité maison).

- **Outillage IA** : Laravel Boost 2.11 (dev) : guidelines injectées dans `CLAUDE.md` (section balisée), skills Laravel et serveur MCP pour Claude Code. Mise à jour par `php artisan boost:update`. Laravel Agent Kit non retenu (starter kit pour bots, sans frontend, hors sujet).

## Qualité et types générés (tâche 5)

- **ESLint/Prettier remplacés par Vite+** : le starter kit fournit `vp check`, qui lance oxlint (lint, mode `typeAware`, `denyWarnings`) et oxfmt (format, mêmes réglages que le Prettier du kit : 4 espaces, guillemets simples, tri Tailwind). Même rôle, une seule commande (`pnpm check`, `pnpm check:fix`), nettement plus rapide ; ajouter ESLint et Prettier ferait double emploi.
- **Larastan niveau 9** (le plus strict) sans baseline ni `@phpstan-ignore` : les routes authentifiées font `$request->user() ?? abort(401)` (échec fermé).
- **Tests d'archi** (`tests/Arch`, suite `Arch`) : `declare(strict_types=1)` partout dans `app/` ; `dd`, `dump`, `ray`, `var_dump` interdits. La règle Pint `declare_strict_types` corrige les fichiers existants (`app`, `config`, `routes`, `database`, `tests`).
- **Types TS depuis PHP** : `spatie/laravel-data` + `spatie/laravel-typescript-transformer` (v3). Les classes `#[TypeScript]` et les DTO `Data` de `app/` produisent `resources/js/generated/generated.d.ts` (`composer types`). Ces fichiers sont **versionnés** : un changement de contrat PHP apparaît dans le diff de la PR, et `composer types:fresh` (dans `ci:check`, donc en CI) échoue si la régénération diffère du commité.
- **Wayfinder** (`resources/js/routes`, `actions`, `wayfinder`) : **non versionné**, régénéré à chaque `pnpm types:check` (`pnpm wayfinder:generate && tsc --noEmit`). Choix : la sortie est volumineuse et déterministe depuis les routes, donc un contrôle de fraîcheur est inutile (régénérer suffit) ; `types:check` passe sur un clone propre sans `pnpm build` ; seul prérequis : `composer install` et `.env` (Wayfinder appelle `php artisan`).
- **pnpm 12** (champ `packageManager` de `package.json` pour la CI ; l'`ARG PNPM_VERSION` du Dockerfile en est une copie, mise à jour dans la même PR par Renovate). pnpm 12 ne lit plus `ignore-scripts` ni `save-exact` dans `.npmrc` (vide) : `saveExact`, `ignoreScripts`, `strictDepBuilds` et la liste blanche `allowBuilds` (vide) sont dans `pnpm-workspace.yaml`. Outils de build (`vite`, Vite+, plugins, TypeScript, Tailwind) en `devDependencies` ; en prod, `pnpm prune --prod --no-optional` ne laisse dans `node_modules` que ce que le bundle SSR externalise.

## Releases (tâche 6b, 2026-12-03)

- **Git flow allégé** (décision d'Alex, 2026-12-03) : `develop` = intégration, branche par défaut, PR de tâche en **squash** ; `main` = production, qui ne reçoit que des releases (`release/*`) et des hotfix (`hotfix/*`) par **merge commit**, rapatriés ensuite dans `develop`. Un check `main-source` refuse les autres sources vers `main`. Cette décision remplace le « GitHub flow » (PR vers `main`) envisagé le matin même.
- **Conventional Commits** sur le **titre de la PR** (check `pr-title`) ; les messages de squash et de merge sont ce titre seul. L'historique de `develop` est linéaire à partir du passage au squash (les PR #1 à #5 ont des commits de fusion).
- **release-please** (`release-type: simple`, 0.x, `bump-minor-pre-major`, `bootstrap-sha` après la tâche 6, `initial-version` 0.1.0 : sans lui la première release serait 1.0.0) calcule la version et le `CHANGELOG.md`. Il tourne sur la **branche de release** (lancée par le workflow « Prepare release ») et non sur `main` : la PR unique vers `main` contient déjà le changelog, d'où **2 merges par release** (release, rapatriement) au lieu de 3. Le tag `vX.Y.Z` et la GitHub Release sont créés par `release.yml` au push sur `main`. `simple` plutôt que `node` ou `php` : aucune publication de paquet ni `version` à maintenir dans `package.json` ou `composer.json` (ce qui toucherait aux lockfiles). Repli : release-please natif sur `main` (3 merges).
- Jeton d'une **GitHub App** dédiée (`contents` et `pull-requests`, ce dépôt seul), stocké dans l'**environnement `release`** (branches `main` et `develop` pour la première release, puis `main` seule : « Prepare release » peut tourner depuis `main`, il lit `develop` par l'API), jamais au niveau du dépôt : la CI doit se déclencher sur les PR ouvertes par l'App, et une branche de tâche ne doit pas pouvoir lire la clé. Alternatives écartées : PAT, `GITHUB_TOKEN` (la CI ne se déclenche pas), semantic-release (publie à chaque merge sans PR de relecture), changesets (pensé pour des paquets npm), tags à la main (oublis).
- Branches `release/**`, `backmerge/**` et `hotfix/**` : rulesets préparés (création réservée à l'App pour les deux premières, commits signés, pas de force push, pas de règle de suppression). Fenêtre de release : rien ne doit être fusionné dans `develop` entre « Prepare release » et le rapatriement (sinon le commit est perdu pour la release suivante) ; `main-source` avertit.
- Tags `v*` : **deux** rulesets préparés dans `.github/rulesets/` (création réservée à l'App ; mise à jour, suppression et non-fast-forward interdites à tous, sans bypass), plus les releases immuables. L'image GHCR publiée à chaque tag et le retour arrière par tag arrivent avec le déploiement (tâche 10) ; celui-ci devra vérifier que le commit du tag descend de `main`.
- **Relecture du `CHANGELOG.md`** à chaque release : chaque ligne vient d'un titre de PR (saisie libre, y compris `@mentions` et liens) ; Alex lit le diff dans la PR de release avant de la merger.

## Versions réellement installées (bootstrap, 2026-12-02)

Laravel 13.45, Octane 2.26, Inertia 3.8 (serveur) / 3.11 (client), React 19.3, Tailwind 4.3, TypeScript 7.0, Pest 5.3, Larastan 3.15, spatie/laravel-data 4.23, spatie/laravel-typescript-transformer 3.3, pnpm 12.25. PHP 8.5 en local (`composer.json` exige ^8.3 ; image Docker en PHP 8.5 (FrankenPHP 1.14, tâche 4)). **Écart au plan** : Pest 5 au lieu de Pest 4, Inertia 3 au lieu de « v2+ » (compatible), outillage front du kit basé sur `vite-plus`.

## Conséquences

- Le mode worker impose de ne jamais garder d'état entre requêtes (voir règles d'isolation dans `CLAUDE.md`).
- Pas d'API pour le mobile en phase 1 : elle sera ajoutée (`/api/v1`, Sanctum) avec la logique déjà dans des Actions.
- Alternatives écartées : API Laravel + SPA, Next.js + API, Livewire/Filament (incompatible Puck).
