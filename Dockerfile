# syntax=docker/dockerfile:1.29.0@sha256:572cebbc2b15e6f84c077742952674889cb63cd5e9b80abdffcbe587b6f19183
# Image unique pour app, worker et ssr (ADR 004). Cibles : dev (local) et prod (JD).
# Images de base épinglées par tag ET digest (reproductible) ; Renovate les mettra à jour (tâche 6).

ARG FRANKENPHP_IMAGE=dunglas/frankenphp:1.14.1-php8.5-trixie@sha256:94e4b93b374810913d093166f516a04622bb93129808e6fa7ebbe1f20a2e6a7b
ARG NODE_IMAGE=node:26.14.0-trixie-slim@sha256:0266f6c9d930c7e62881a56f737231ea23fc02b0e96703da0784a09032f71389
ARG COMPOSER_IMAGE=composer:2.11.3@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365

FROM ${NODE_IMAGE} AS node
FROM ${COMPOSER_IMAGE} AS composer

# ---------------------------------------------------------------- base
FROM ${FRANKENPHP_IMAGE} AS base

# Ne jamais suivre le public/hot de l'hôte (Vite de `composer dev`) : un conteneur sert toujours public/build.
# Valeur par défaut de l'image, pour ne pas dépendre d'un .env.docker à jour.
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1 \
    VITE_HOT_FILE=/tmp/vite-hot-disabled

# Correctif de sécurité Debian pas encore dans l'image de base au 2026-12-03 (Trivy, CVE-2026-124851 sur libzstd1 : HIGH,
# corrigé en 1.5.7+dfsg-1+deb13u1 ; 2026-12-04 : CVE-2026-107494 et CVE-2026-124709 sur OpenSSL 3.5.9, HIGH, corrigées en 3.5.10). Sans effet une fois l'image de base mise à jour : À RETIRER à la prochaine PR Renovate
# « docker base images » (vérifier avec `dpkg -s libzstd1` dans l'image de base).
# 2026-12-09 : glibc (libc6, libc-bin, libc6-dev, libc-dev-bin : HIGH, corrigée en 2.41-12+deb13u6) et linux-libc-dev
# (CRITICAL, corrigé en 6.12.121-1) ne sont pas encore dans FrankenPHP 1.14.1 : même retrait à prévoir.
# 2026-12-17 : shadow (passwd, login.defs : CVE-2026-150246, HIGH, corrigée en 1:4.17.5-0+deb13u1) : même retrait à prévoir.
RUN apt-get update \
    && apt-get install -y --no-install-recommends --only-upgrade libzstd1 libssl3t64 openssl openssl-provider-legacy \
       libc6 libc-bin libc6-dev libc-dev-bin linux-libc-dev passwd login.defs \
    && install-php-extensions pdo_pgsql pcntl intl zip bcmath gd opcache \
    && rm -rf /var/lib/apt/lists/*

# Node : binaire seul (le serveur SSR n'a besoin de rien d'autre). Pas de npm/pnpm/composer dans l'image prod.
COPY --from=node /usr/local/bin/node /usr/local/bin/node

# Utilisateur sans privilège (ports > 1024 seulement).
ENV XDG_DATA_HOME=/data XDG_CONFIG_HOME=/config \
    COMPOSER_HOME=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer/cache \
    PNPM_HOME=/tmp/pnpm npm_config_cache=/tmp/npm
RUN mkdir -p /app /data/caddy /config/caddy && chown -R www-data:www-data /app /data /config
WORKDIR /app

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/entrypoint
ENTRYPOINT ["entrypoint"]
USER www-data

# ---------------------------------------------------------------- tools (build et dev seulement)
FROM base AS tools
ARG PNPM_VERSION=12.25.1
USER root
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && npm install --global --ignore-scripts "pnpm@${PNPM_VERSION}" \
    && npm cache clean --force
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
USER www-data

# ---------------------------------------------------------------- vendor (prod, sans dev)
FROM tools AS vendor
COPY --chown=www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

# ---------------------------------------------------------------- build des assets (Vite + SSR)
FROM tools AS build
COPY --chown=www-data . .
COPY --from=vendor --chown=www-data /app/vendor ./vendor
# Wayfinder appelle `php artisan` pendant le build : ni base ni clé réelle n'y sont requises.
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi \
    && pnpm install --frozen-lockfile \
    && pnpm build:ssr \
    && pnpm prune --prod --no-optional --ignore-scripts

# ---------------------------------------------------------------- dev (local)
# Le code est monté depuis l'hôte (compose.override.yaml) ; vendor et node_modules vivent dans des volumes.
FROM tools AS dev
ENV APP_ENV=local PHP_OPCACHE_VALIDATE_TIMESTAMPS=1
# `sockets` : exigée par pestphp/pest-plugin-browser (dépendance de dev, tâche 24c) ; jamais dans l'image prod.
USER root
RUN install-php-extensions sockets
USER www-data
COPY --chown=www-data composer.json composer.lock package.json pnpm-lock.yaml pnpm-workspace.yaml .npmrc ./
RUN composer install --no-scripts --no-autoloader --no-interaction --prefer-dist \
    && pnpm install --frozen-lockfile
COPY --chown=www-data . .
RUN composer dump-autoload --optimize --no-scripts

# ---------------------------------------------------------------- prod (JD)
# Sans Composer, pnpm ni sources front ; seulement ce que l'application exécute. Le healthcheck est porté par
# Compose (local) ou par le déploiement (JD) : curl sur /up depuis le conteneur app.
FROM base AS prod
ENV APP_ENV=production APP_DEBUG=false PHP_OPCACHE_VALIDATE_TIMESTAMPS=0 IMAGE_TARGET=prod
# En-têtes et chaîne de compilation (libc6-dev, linux-libc-dev, g++) inutiles à l'exécution : moins de surface, moins de CVE.
USER root
RUN apt-get purge -y linux-libc-dev libc6-dev libc-dev-bin \
    && apt-get autoremove -y \
    && rm -rf /var/lib/apt/lists/*
USER www-data
COPY --chown=www-data artisan composer.json ./
COPY --chown=www-data app ./app
COPY --chown=www-data bootstrap ./bootstrap
COPY --chown=www-data config ./config
COPY --chown=www-data database ./database
COPY --chown=www-data public ./public
COPY --chown=www-data routes ./routes
COPY --chown=www-data resources/views ./resources/views
COPY --chown=www-data lang ./lang
COPY --chown=www-data storage ./storage
COPY --chown=www-data docker/caddy ./docker/caddy
COPY --from=build --chown=www-data /app/vendor ./vendor
COPY --from=build --chown=www-data /app/public/build ./public/build
COPY --from=build --chown=www-data /app/bootstrap/ssr ./bootstrap/ssr
COPY --from=build --chown=www-data /app/bootstrap/ssr-guest ./bootstrap/ssr-guest
# Le bundle SSR importe React et Inertia depuis node_modules (externalisés par Vite).
COPY --from=build --chown=www-data /app/node_modules ./node_modules
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi
