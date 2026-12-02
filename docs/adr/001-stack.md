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
- **Fichiers** : stockage S3 privé (MinIO en local).
- **Qualité** : Pest, Larastan, Pint, ESLint/Prettier, `tsc`, audits de dépendances, gitleaks, Trivy, Renovate.
- Éditeur Puck, types PHP vers TS (laravel-data, Wayfinder) : voir le plan et l'ADR 005 à venir.

- **Outillage IA** : Laravel Boost 2.11 (dev) : guidelines injectées dans `CLAUDE.md` (section balisée), skills Laravel et serveur MCP pour Claude Code. Mise à jour par `php artisan boost:update`. Laravel Agent Kit non retenu (starter kit pour bots, sans frontend, hors sujet).

## Versions réellement installées (bootstrap, 2026-12-02)

Laravel 13.45, Octane 2.26, Inertia 3.8 (serveur) / 3.11 (client), React 19.3, Tailwind 4.3, TypeScript 5.9, Pest 5.3, Larastan 3.15. PHP 8.5 en local (`composer.json` exige ^8.3 ; image Docker en PHP 8.5 (FrankenPHP 1.14, tâche 4)). **Écart au plan** : Pest 5 au lieu de Pest 4, Inertia 3 au lieu de « v2+ » (compatible), outillage front du kit basé sur `vite-plus`.

## Conséquences

- Le mode worker impose de ne jamais garder d'état entre requêtes (voir règles d'isolation dans `CLAUDE.md`).
- Pas d'API pour le mobile en phase 1 : elle sera ajoutée (`/api/v1`, Sanctum) avec la logique déjà dans des Actions.
- Alternatives écartées : API Laravel + SPA, Next.js + API, Livewire/Filament (incompatible Puck).
