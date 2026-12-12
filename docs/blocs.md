# Blocs du site du mariage (ADR 005)

Règles détaillées des blocs, de la mise en page en arbre et du rendu serveur. Résumé dans `CLAUDE.md` ; décision dans `docs/adr/005-puck-blocs-site.md`.

- un bloc = une définition Zod 4 (`resources/js/blocks/definitions/`, `defineBlock`), jamais deux sources. `pnpm blocks:schemas` régénère `resources/blocks/site-document.schema.json` (versionné, CI : `pnpm blocks:check`) ;
- PHP valide avec `BlockValidator` (objets `json_decode(…, false)`, jamais un tableau).
- Le composant du site du mariage (`blocks/views/`) ne prend que le **type** de la définition : l'entrée du site du mariage n'importe ni Zod ni Puck (test d'archi et de build).
- Le rendu serveur retire les blocs désactivés ou hors audience **avant** les données et les props.
- Puck n'est que l'éditeur du back-office (`no-external.css`, jamais de CDN ; aucune page ne le charge avant la tâche 39).
- **Le document est un arbre** (tâche 36) : racine = sections seulement ; section, colonnes (1 à 4, champs `slot` de Puck `column1`..`column4`, blocs stockés dans les props du conteneur, `zones` vide), blocs ou **sous-section** (colonnes de blocs seulement) : 3 niveaux au plus, refusé par Zod, par le JSON Schema et par `BlockValidator` (`SiteLayout`).
- Réglages (répartition, écart, espaces, fond, largeur, ordre mobile, effet `reveal`) en **jetons** (`layout-tokens.ts`, `content-tokens.ts`), jamais de pixels libres ni de `style` ; une classe par jeton dans `views/section.tsx`.
- Blocs de **données** (accueil, programme, infos, répondre) et **libres** (titre, texte, image, bouton, espace, histoire, texte-image) = les feuilles de `registry.ts` (`leafDefinitions`) ; un bloc de plus = une définition dans `leafDefinitions`, sa vue (`views/index.tsx`, typé) puis `pnpm blocks:schemas`.
- Le rendu serveur parcourt l'arbre et filtre `enabled`/audience à chaque niveau avant les enfants, les données et les props (`GuestBlockData::columns`).
- Effets d'apparition : `data-reveal` + CSS seul (`guest.css`, coupé par `prefers-reduced-motion`).
- Le JSON Schema généré utilise des `$ref` (`reused: 'ref'`) : `BlockSchema::blocks()` cherche `x-block` dans tout le document.
- Langues : liste fermée `LOCALES` (`fr` obligatoire).
- Texte riche = texte à paragraphes (`richText()`), jamais de HTML ni `dangerouslySetInnerHTML` ; `happy-dom` ne sert qu'aux tests.
- Brouillon d'un mariage : domaine `Site` (`site_pages`, `SaveSiteDraft`/`ReadSiteDraft`, `schema_version` + `ContentMigrator`) ; document lu en texte JSON puis `json_decode(…, false)`, jamais un cast `array`.
- Fournisseurs de données (`DataProviders`, tâche 38b) : `household_events` (Programme) et `rsvp_deadline` (Répondre), dans `app/Domains/Site/Public/Providers/`. Ils lisent le foyer de la SESSION (`GuestViewer`, mariage compris : m181), jamais la requête ; un anonyme ne reçoit rien. Un nouveau fournisseur s'enregistre dans `BlocksServiceProvider`. `DemoSite::register(app())` ne sert plus qu'aux tests de rendu sur données fictives.
- SSR : un bundle et un serveur Node par hôte (`pnpm build:ssr:guest`, port 13715, `HostBoundSsrGateway`).
