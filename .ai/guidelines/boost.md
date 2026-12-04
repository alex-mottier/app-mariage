# Laravel Boost

## Outils

- Boost est un serveur MCP propre à ce projet : préférer ses outils aux commandes shell ou à la lecture de fichiers.
- `database-query` : requêtes en lecture seule. `database-schema` : structure des tables avant une migration ou un modèle.
- `get-absolute-url` : schéma, hôte et port corrects avant de partager une URL.
- `browser-logs` : erreurs récentes du navigateur seulement.

## Documentation

- Utiliser `search-docs` avant un changement qui dépend d'une API, d'une configuration ou d'un comportement propre à une version de l'écosystème Laravel. Inutile pour un simple texte.
- Passer `packages` pour cibler ; plusieurs requêtes larges par sujet (`['rate limiting', 'routing rate limiting']`) ; ne pas répéter le nom du paquet dans la requête.

## Artisan

- Lancer les commandes `php artisan` directement. `php artisan list` et `--help` pour découvrir les options.
- `php artisan route:list` (filtres `--method`, `--name`, `--path`, `--except-vendor`) et `php artisan config:show app.name`.
- `--no-interaction` sur toute commande Artisan.
