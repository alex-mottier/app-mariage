# App mariage

SaaS multi-mariages : site invité personnalisé, invitations par QR, RSVP par événement, gestion des invités, planning. Phase 1 = socle web. Monolithe modulaire Laravel + Inertia/React, hébergé en Suisse (Infomaniak, voir `docs/adr/`).

## Règles du lab (non négociables)
- **Jamais de commit sur `main`.** Une branche par tâche (`chore/…`, `feat/…`, `infra/…`), une PR par branche, **Alex merge**.
- Les specs, le plan et les tâches sont dans **`~/projects/ai_lab/Projets/app-mariage/`** (`plan.md`, `taches-J0.md`, `taches-J1.md`, `infra.md`, `securite.md`, `_etat.md`). Lancer Claude Code avec `claude --add-dir ~/projects/ai_lab`.
- Ne démarrer une tâche que si ses entrées sont `validé`. Les critères d'acceptation de la tâche définissent « fini ». Lire `_etat.md` en premier, le mettre à jour en fin de session, puis s'arrêter pour la review.
- Code, identifiants et commits en anglais (`chore: …`, `feat: …`) ; textes d'interface en français (i18n, aucune chaîne en dur dans les composants). Documentation en français.
- Ne jamais créer de compte ou de ressource payante, ni déployer, sans accord explicite d'Alex.

## Stack
Laravel 13, PHP 8.4+, Octane + **FrankenPHP (mode worker)**, Inertia 3, React 19 + TypeScript, Tailwind 4, shadcn/ui, PostgreSQL 17, queues `database`, S3 privé (MinIO en local), Pest, Larastan, Pint, ESLint/Prettier. Détail : `docs/adr/001-stack.md`.

## Commandes
```bash
composer install && pnpm install      # dépendances (scripts npm désactivés : .npmrc ignore-scripts)
cp .env.example .env && php artisan key:generate
php artisan octane:start --server=frankenphp   # serveur worker (binaire ./frankenphp téléchargé par octane:install, ignoré par git)
pnpm dev / pnpm build                  # Vite
composer test                          # Pint (check) + Larastan + Pest
composer lint                          # Pint (corrige)
pnpm check / pnpm check:fix            # lint + format front
pnpm types:check                       # tsc --noEmit
```
Les cibles `make up / down / test / seed` (Docker, même image que la prod) arrivent avec la tâche 4. Domaines locaux prévus : `app.mariage.localhost`, `admin.mariage.localhost`, `<slug>.invites.localhost` (HTTPS).

## Frontières de domaines
Monolithe modulaire (ADR 002) : `app/Domains/<Domaine>/{Public,Internal}` + noyau `Core` (Weddings, People, Events). Domaines : Access, Guests/Rsvp, Site, Planning, Search, Export, Compliance.
- Un domaine n'importe que le `Public` (Actions, Queries, Events) d'un autre domaine, ou `Core`. Jamais son `Internal` (modèles, Policies). Un test d'archi l'imposera (tâche 13).
- `Http/` : contrôleurs minces, FormRequests, DTO laravel-data vers props Inertia. La logique métier vit dans des **Actions** (réutilisables par une future API mobile).
- Support transverses : `Support/Tenancy`, `Support/Blocks`, `Support/Crypto`.

## Règles d'isolation multi-mariages (S5, S6, S7)
- Toute table métier : `id` UUIDv7 et `wedding_id` ; modèles avec le trait `BelongsToWedding` (scope global + remplissage auto).
- `WeddingContext` lié en **`scoped`** (réinitialisé par Octane à chaque requête et job) et **fail-closed** : contexte absent = exception, jamais « pas de filtre ».
- Interdits hors liste blanche explicite : `DB::table`, `DB::select`/SQL brut, `withoutGlobalScopes`, règles `exists:`/`unique:` en chaîne (utiliser `WeddingRule`).
- Cache `w:{id}:…` et fichiers `weddings/{id}/…` via les helpers, jamais `Cache::`/`Storage::` directs dans `Domains/`.
- Aucun état statique mutable ni singleton avec état de requête (mode worker).
- Pas de RLS PostgreSQL en phase 1 (à réévaluer avant l'inscription libre).
- Toute PR marquée security inclut un test d'isolation A/B (helper documenté après la tâche 16).

## Règles de sécurité (S1-S19 résumées ; détail : `securite.md`)
- **S1 robots d'aperçu** : un GET ne consomme jamais un lien à usage unique (POST seulement) ; balises OG génériques ; marquer les aperçus au journal.
- **S2 jeton dans les journaux/Referer** : `/i/{token}` répond 303 vers une URL propre ; masquer `/i/*` (proxy, Laravel, suivi d'erreurs) ; `Referrer-Policy: no-referrer` ; limite de débit.
- **S3 session invité** : `session()->regenerate()` à l'échange ; révocation revérifiée à chaque requête ; cookies `__Host-`, `Secure`, `HttpOnly`, `SameSite=Lax`, `SESSION_DOMAIN` vide ; le foyer appartient au mariage du sous-domaine.
- **S4 XSS éditeur** : jamais `dangerouslySetInnerHTML` ; texte riche assaini côté serveur ; URL `https:`/`mailto:` seulement ; CSP stricte ; domaine invité distinct du back-office.
- **S5 contournement du scope** : voir isolation ci-dessus ; tests d'archi.
- **S6 état résiduel worker** : contexte réinitialisé par requête et par job (un job sans `wedding_id` échoue).
- **S7 RLS** : non en phase 1, réévaluation planifiée.
- **S8 props Inertia** : uniquement des DTO laravel-data ; props partagées minimales (distinctes pour le site invité) ; une prop sensible n'est déclarée que si autorisée ; `Cache-Control: private, no-store` sur les pages personnalisées.
- **S9 élévation de droits** : on n'accorde que ce qu'on a (groupes porteurs de grants inclus), pas d'auto-modification ; `budget.view` vérifié sur tout montant ; chaque route du back-office a une Policy (refus par défaut).
- **S10 « Voir comme… »** : lecture seule (aucun POST), audité.
- **S11 admin plateforme** : TOTP obligatoire, sous-domaine dédié, `is_platform_admin` non `fillable`, contournements du scope audités, pas d'allergies dans la console.
- **S12 santé** : jamais en clair dans journaux, `audit_events.meta`, `rsvp_submissions`, suivi d'erreurs ou export ; permission `guests.health.view`.
- **S13 clés** : chiffreur santé à clé dédiée (distincte d'`APP_KEY`), hors image et hors sauvegardes ; `APP_PREVIOUS_KEYS` pour la rotation.
- **S14 uploads** : rasters seulement (`finfo`), ré-encodage, EXIF supprimé, taille max, bucket privé + URL signées, `nosniff`.
- **S15 import/export** : import en job avec limites ; préfixer `'` les cellules CSV commençant par `= + - @`.
- **S16 fichiers sensibles** : PDF des QR et exports privés, route authentifiée, expiration 24-48 h, purge, audit.
- **S17 secrets/config** : jamais de secret dans le code ni le vault ; `APP_DEBUG=false` en prod ; pas de Telescope/Debugbar en prod ; gitleaks en CI.
- **S18 dépendances** : versions exactes, lockfiles, `composer audit` + `pnpm audit`, Renovate, scripts d'installation npm désactivés (liste blanche explicite).
- **S19 bourrage d'identifiants** : limites de débit, TOTP proposé aux mariés, e-mail à la nouvelle connexion.
- **C conformité** : polices auto-hébergées, OpenStreetMap, aucun service tiers hors Suisse/UE pour les données invités ; purges planifiées (allergies J+30 après le mariage, journaux d'accès 90 j, exports 48 h).

## Conventions
- `declare(strict_types=1)` partout ; Larastan doit passer ; Pint formate.
- UUIDv7 partout ; montants en centimes + devise.
- Une tâche = une branche = une PR courte. Commits petits et clairs, terminés par la ligne `Co-Authored-By` de l'agent.
- Ne jamais éditer une migration existante : en créer une nouvelle.
- Secrets : variables d'environnement uniquement (`.env` ignoré par git ; `.env.example` sans valeur sensible).
