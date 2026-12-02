#!/bin/sh
# Point d'entrée commun app/worker/ssr. Les commandes viennent de compose.
set -eu

cd /app
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Local : migrations au démarrage du seul service qui le demande. En prod, c'est le pipeline de déploiement.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

if [ "${APP_ENV:-}" = "production" ]; then
    php artisan optimize
fi

exec "$@"
