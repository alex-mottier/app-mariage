#!/bin/sh
# Point d'entrée commun app/worker/ssr. Les commandes viennent de compose.
set -eu

cd /app
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Clé santé (S13) avant toute migration, pour tous les rôles et tous les environnements, local compris : absente, invalide ou égale à APP_KEY,
# le conteneur refuse de démarrer plutôt que de chiffrer avec la mauvaise clé (ou de planter à la première allergie).
php artisan health:check

# Local : migrations au démarrage du seul service qui le demande. En prod, c'est le pipeline de déploiement.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

# Image de production (cible `prod`, IMAGE_TARGET posé par le Dockerfile) : jamais en environnement de développement,
# qui désactiverait la garde des hôtes et réactiverait devtools et route `storage` (ADR 003).
if [ "${IMAGE_TARGET:-}" = "prod" ]; then
    case "${APP_ENV:-}" in
        local | testing | "")
            echo "Refus de démarrer : l'image de production exige APP_ENV différent de local et testing (APP_ENV='${APP_ENV:-}')." >&2
            exit 1
            ;;
    esac
fi

# Hôtes (ADR 003) pour tous les rôles (app, worker, ssr, scheduler) : un conteneur mal configuré refuse de démarrer.
# Pas en local ni en test, ni pendant le build de l'image (le build n'exécute pas l'entrypoint).
case "${APP_ENV:-}" in
    local | testing) ;;
    *) php artisan hosts:check ;;
esac

if [ "${APP_ENV:-}" = "production" ]; then
    php artisan optimize
fi

exec "$@"
