# Chiffrement des données de santé (S12, S13)

Allergies et régimes sont chiffrés par une clé **dédiée**, `HEALTH_KEY`, distincte d'`APP_KEY`. Une rotation d'`APP_KEY` (sessions, cookies) ne touche pas la santé, et une fuite d'`APP_KEY` ne rend pas les allergies lisibles.

## Utiliser le chiffreur

- Colonne d'un modèle : cast `App\Support\Crypto\HealthEncrypted` (colonne `text`). Ne jamais utiliser le cast `encrypted` de Laravel, qui chiffre avec `APP_KEY`.
- Code qui chiffre à la main : `App\Support\Crypto\HealthEncrypter::fromConfig()` (`encrypt`, `decrypt`).
- Sans clé valide, lecture et écriture lèvent `HealthKeyException` (fail-closed). Le message ne contient jamais une clé.
- Une valeur de santé ne va jamais dans un journal, un `audit_events.meta`, un export en clair ni un message d'erreur (S12).

## Clé

- Générer : `echo "base64:$(openssl rand -base64 32)"`.
- `HEALTH_KEY` vit dans l'environnement du serveur : hors dépôt, hors image, hors sauvegardes de base. Elle est refusée si elle est égale à `APP_KEY`.
- `php artisan health:check` (lancé par `docker/entrypoint.sh` dans tous les environnements) échoue si la clé est absente, mal formée ou égale à `APP_KEY` : le conteneur ne démarre pas.
- Local Docker : `make up` (cible `make env`) génère `HEALTH_KEY` dans `.env.docker` si elle manque.
- Tests : `phpunit.xml` fournit une clé fictive (aucun secret) ; la CI n'a rien à configurer.

## Rotation

1. Mettre la clé actuelle dans `HEALTH_PREVIOUS_KEYS` (liste séparée par des virgules) et la nouvelle dans `HEALTH_KEY`.
2. Redéployer : les anciennes données restent lisibles, les nouvelles s'écrivent avec la nouvelle clé.
3. `php artisan health:reencrypt` réécrit toutes les valeurs encore chiffrées avec une ancienne clé.
4. Retirer l'ancienne clé de `HEALTH_PREVIOUS_KEYS`.

Les clés ne passent jamais en argument de commande (historique du shell, liste des processus).

## Déclarer une colonne rechiffrable

Le domaine qui stocke de la santé fournit une classe `App\Support\Crypto\HealthColumn` (parcours de ses mariages via `WeddingContext::run`, réécriture des seules valeurs qui dépendent d'une ancienne clé) et l'ajoute à `config/health.php`, entrée `sources`. La liste est vide tant que les tâches 24 et 34 n'ont pas livré de colonne.
