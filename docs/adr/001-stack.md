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
- Éditeur Puck, types PHP vers TS (laravel-data, Wayfinder) : voir le plan et l'ADR 005 à venir.

- **Outillage IA** : Laravel Boost 2.11 (dev) : guidelines injectées dans `CLAUDE.md` (section balisée), skills Laravel et serveur MCP pour Claude Code. Mise à jour par `php artisan boost:update`. Laravel Agent Kit non retenu (starter kit pour bots, sans frontend, hors sujet).

## Qualité et types générés (tâche 5)

- **ESLint/Prettier remplacés par Vite+** : le starter kit fournit `vp check`, qui lance oxlint (lint, mode `typeAware`, `denyWarnings`) et oxfmt (format, mêmes réglages que le Prettier du kit : 4 espaces, guillemets simples, tri Tailwind). Même rôle, une seule commande (`pnpm check`, `pnpm check:fix`), nettement plus rapide ; ajouter ESLint et Prettier ferait double emploi.
- **Larastan niveau 9** (le plus strict) sans baseline ni `@phpstan-ignore` : les routes authentifiées font `$request->user() ?? abort(401)` (échec fermé).
- **Tests d'archi** (`tests/Arch`, suite `Arch`) : `declare(strict_types=1)` partout dans `app/` ; `dd`, `dump`, `ray`, `var_dump` interdits. La règle Pint `declare_strict_types` corrige les fichiers existants (`app`, `config`, `routes`, `database`, `tests`).
- **Types TS depuis PHP** : `spatie/laravel-data` + `spatie/laravel-typescript-transformer` (v3). Les classes `#[TypeScript]` et les DTO `Data` de `app/` produisent `resources/js/generated/generated.d.ts` (`composer types`). Ces fichiers sont **versionnés** : un changement de contrat PHP apparaît dans le diff de la PR, et `composer types:fresh` (dans `ci:check`, donc en CI) échoue si la régénération diffère du commité.
- **Wayfinder** (`resources/js/routes`, `actions`, `wayfinder`) : **non versionné**, régénéré à chaque `pnpm types:check` (`pnpm wayfinder:generate && tsc --noEmit`). Choix : la sortie est volumineuse et déterministe depuis les routes, donc un contrôle de fraîcheur est inutile (régénérer suffit) ; `types:check` passe sur un clone propre sans `pnpm build` ; seul prérequis : `composer install` et `.env` (Wayfinder appelle `php artisan`).
- **pnpm 12** (champ `packageManager` de `package.json` pour la CI ; l'`ARG PNPM_VERSION` du Dockerfile en est une copie, mise à jour dans la même PR par Renovate). pnpm 12 ne lit plus `ignore-scripts` ni `save-exact` dans `.npmrc` (vide) : `saveExact`, `ignoreScripts`, `strictDepBuilds` et la liste blanche `allowBuilds` (vide) sont dans `pnpm-workspace.yaml`. Outils de build (`vite`, Vite+, plugins, TypeScript, Tailwind) en `devDependencies` ; en prod, `pnpm prune --prod --no-optional` ne laisse dans `node_modules` que ce que le bundle SSR externalise.

## Releases (tâche 6b)

- **GitHub flow** : une branche par tâche, PR vers `main`, pas de branche de release. **Conventional Commits** imposés sur le **titre de la PR** (check `pr-title`).
- **Merge en squash uniquement** (ruleset `main`) : un commit par PR, dont le message est le titre de la PR. L'historique de `main` est donc linéaire et lisible par un outil, et la signature du commit de fusion est celle de GitHub (le ruleset exige des commits signés).
- **release-please** (`release-type: simple`, 0.x, `bump-minor-pre-major`) : une PR de release tient à jour `CHANGELOG.md` et `version.txt` ; la merger crée le tag `vX.Y.Z` et la GitHub Release. `simple` plutôt que `node` ou `php` : aucune publication de paquet, et pas de `version` à maintenir dans `package.json` ou `composer.json` (ce qui toucherait aux lockfiles).
- Jeton d'une **GitHub App** dédiée (`contents` et `pull-requests`, ce dépôt seul), pas de PAT et pas de `GITHUB_TOKEN` : la CI doit se déclencher sur la PR de release. Alternatives écartées : semantic-release (publie à chaque merge, sans PR de relecture), changesets (conçu pour des paquets npm), tags à la main (oublis).
- Tags `v*` protégés par un ruleset de tags (préparé dans `.github/rulesets/`). L'image GHCR publiée à chaque tag et le retour arrière par tag arrivent avec le déploiement (tâche 10).

## Versions réellement installées (bootstrap, 2026-12-02)

Laravel 13.45, Octane 2.26, Inertia 3.8 (serveur) / 3.11 (client), React 19.3, Tailwind 4.3, TypeScript 7.0, Pest 5.3, Larastan 3.15, spatie/laravel-data 4.23, spatie/laravel-typescript-transformer 3.3, pnpm 12.25. PHP 8.5 en local (`composer.json` exige ^8.3 ; image Docker en PHP 8.5 (FrankenPHP 1.14, tâche 4)). **Écart au plan** : Pest 5 au lieu de Pest 4, Inertia 3 au lieu de « v2+ » (compatible), outillage front du kit basé sur `vite-plus`.

## Conséquences

- Le mode worker impose de ne jamais garder d'état entre requêtes (voir règles d'isolation dans `CLAUDE.md`).
- Pas d'API pour le mobile en phase 1 : elle sera ajoutée (`/api/v1`, Sanctum) avec la logique déjà dans des Actions.
- Alternatives écartées : API Laravel + SPA, Next.js + API, Livewire/Filament (incompatible Puck).
