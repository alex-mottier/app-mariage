# Chiffrement des données de santé (S12, S13)

Allergies et régimes sont chiffrés par une clé **dédiée**, `HEALTH_KEY`, distincte d'`APP_KEY`. Une rotation d'`APP_KEY` (sessions, cookies) ne touche pas la santé, et une fuite d'`APP_KEY` ne rend pas les allergies lisibles.

## Utiliser le chiffreur

- Colonne d'un modèle : cast `App\Support\Crypto\HealthEncrypted` (colonne `text`). Ne jamais utiliser le cast `encrypted` de Laravel, qui chiffre avec `APP_KEY`.
- Code qui chiffre à la main : `App\Support\Crypto\HealthEncrypter::fromConfig()` (`encrypt`, `decrypt`).
- Sans clé valide, lecture et écriture lèvent `HealthKeyException` (fail-closed). Le message d'erreur ne contient jamais une clé. La trace de pile non plus pour nos classes : les paramètres porteurs d'une clé ou d'une valeur (`HealthEncrypter`, cast `HealthEncrypted`) portent `#[\SensitiveParameter]`, testé sur `getTrace()`. Les niveaux de Laravel (`Model::setAttribute`…) ne sont couverts que par `zend.exception_ignore_args = On` dans `docker/php/php.ini` (PR #75) : ne jamais le retirer.
- Une valeur de santé ne va jamais dans un journal, un `audit_events.meta`, un export en clair ni un message d'erreur (S12).

## Clé

- Générer : `echo "base64:$(openssl rand -base64 32)"`.
- `HEALTH_KEY` vit dans l'environnement du serveur : hors dépôt, hors image, hors sauvegardes de base. Elle est refusée si elle est égale à `APP_KEY`.
- `php artisan health:check` (lancé par `docker/entrypoint.sh` dans tous les environnements) échoue si la clé est absente, mal formée ou égale à `APP_KEY` : le conteneur ne démarre pas.
- Local Docker : `make up` (cible `make env`) génère `HEALTH_KEY` dans `.env.docker` si elle manque (rien n'est écrit si `openssl` échoue) et met le fichier en `600`. L'entrypoint lance `health:check` avant `migrate`.
- Tests : `phpunit.xml` fournit une clé fictive (aucun secret) ; la CI n'a rien à configurer.

## Rotation

1. Mettre la clé actuelle dans `HEALTH_PREVIOUS_KEYS` (liste séparée par des virgules) et la nouvelle dans `HEALTH_KEY`.
2. Redéployer : les anciennes données restent lisibles, les nouvelles s'écrivent avec la nouvelle clé.
3. `php artisan health:reencrypt` réécrit toutes les valeurs encore chiffrées avec une ancienne clé.
4. Retirer l'ancienne clé de `HEALTH_PREVIOUS_KEYS`.

Sans source déclarée, `health:reencrypt` n'a rien réécrit : il le dit et demande de garder l'ancienne clé. Ne la retirer qu'après un compte rendu de source.

Les clés ne passent jamais en argument de commande (historique du shell, liste des processus).

## Déclarer une colonne rechiffrable

Le domaine qui stocke de la santé fournit une classe `App\Support\Crypto\HealthColumn` (parcours de ses mariages via `WeddingContext::run`, réécriture des seules valeurs qui dépendent d'une ancienne clé) et l'ajoute à `config/health.php`, entrée `sources`. `columns()` liste les colonnes couvertes. Le test `tests/Arch/HealthColumnsTest.php` exige que toute colonne castée en `HealthEncrypted` soit dans `$hidden` du modèle (sinon `toArray()`, `toJson()` et les journaux la rendent en clair) et déclarée par une source. La liste est vide tant que les tâches 24 et 34 n'ont pas livré de colonne.
