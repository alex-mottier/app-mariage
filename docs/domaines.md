# Domaines : exemple minimal

Détail déplacé de `CLAUDE.md` (section « Frontières de domaines »). Voir aussi `docs/adr/002-monolithe-modulaire.md`.

- Exemple minimal : `app/Domains/Compliance/` (durées de conservation de `config/compliance.php`, sans table).
    - **Action** `Public/Actions/ComputePurgeDate` : classe `final readonly` invocable, une intention, entrées typées, injectée par le conteneur ; appelable depuis un contrôleur, un job ou une API.
    - **Query** `Public/Queries/ListRetentionRules` : même forme, lit sans modifier, renvoie un DTO laravel-data (`Public/Data/RetentionRuleData`) et jamais un modèle.
    - `Internal/RetentionCatalog` (lecture de la config) n'est pas utilisable hors de `Compliance`. Pas d'état statique ; dépendances par le constructeur. Tests : `tests/Feature/Domains/Compliance/`.
    - Appel depuis l'extérieur : `app(ComputePurgeDate::class)('allergies', $weddingDate)`.
