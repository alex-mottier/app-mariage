# Environnement local Docker (tâche 4). Tout passe par `.env.docker` (jamais par le `.env` de Laravel).
# Prérequis : Docker Desktop lancé. `make help` liste les cibles.

SHELL := /bin/bash
COMPOSE := docker compose --env-file .env.docker
# Charge les variables d'hôtes et de ports pour l'affichage des URL.
-include .env.docker
SERVICES := app worker ssr ssr-guest postgres mailpit s3

.DEFAULT_GOAL := help
.PHONY: check-cookies check-bucket help env assets up up-prod down reset ps logs shell test test-pg seed migrate deps build reload job-test urls trust untrust

help: ## Liste les cibles
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  make %-10s %s\n", $$1, $$2}'

env: ## Crée .env.docker (APP_KEY et HEALTH_KEY générées), ou ajoute HEALTH_KEY si elle manque
	@# Point de montage du masque docker/empty.env : on le crée nous-mêmes (vide) pour qu'il ne soit pas créé par Docker.
	@[ -e .env ] || touch .env
	@if [ ! -f .env.docker ]; then \
		key="base64:$$(openssl rand -base64 32)"; \
		[ "$$key" != "base64:" ] || { echo "openssl n'a pas produit de clé : rien n'est écrit." >&2; exit 1; }; \
		cp .env.docker.example .env.docker; \
		sed -i.bak "s|^APP_KEY=.*|APP_KEY=$$key|" .env.docker && rm -f .env.docker.bak; \
		echo "Créé .env.docker (APP_KEY générée)."; \
	fi
	@# Clé santé (S13), distincte d'APP_KEY : générée si .env.docker n'en a pas (ancien fichier compris), jamais écrasée.
	@if ! grep -Eq '^HEALTH_KEY=.+' .env.docker; then \
		key="base64:$$(openssl rand -base64 32)"; \
		[ "$$key" != "base64:" ] || { echo "openssl n'a pas produit de clé : HEALTH_KEY non écrite." >&2; exit 1; }; \
		sed -i.bak "/^HEALTH_KEY=/d" .env.docker && rm -f .env.docker.bak; \
		if [ -s .env.docker ] && [ -n "$$(tail -c1 .env.docker)" ]; then echo >> .env.docker; fi; \
		printf 'HEALTH_KEY=%s\n' "$$key" >> .env.docker; \
		echo "HEALTH_KEY générée dans .env.docker."; \
	fi
	@chmod 600 .env.docker

assets: env ## Construit les assets Vite + le bundle SSR s'ils manquent (cible dev)
	@if [ ! -f public/build/manifest.json ] || [ ! -d bootstrap/ssr ] || [ ! -d bootstrap/ssr-guest ]; then \
		$(COMPOSE) run --rm --no-deps -e RUN_MIGRATIONS=false app pnpm build:ssr; \
	fi

up: env ## Démarre tout (build de l'image, migrations, assets) ; services en restart: unless-stopped
	$(COMPOSE) build
	$(MAKE) assets
	$(COMPOSE) up -d --wait $(SERVICES)
	@$(MAKE) --no-print-directory urls

up-prod: env ## Essai de la cible prod (image autonome, sans montage), sur les mêmes ports
	APP_TARGET=prod $(COMPOSE) -f compose.yaml -f compose.prod.yaml up -d --build --wait $(SERVICES)

down: ## Arrête et supprime les conteneurs (les données restent dans les volumes)
	$(COMPOSE) down

reset: ## DESTRUCTIF (confirmation) : supprime aussi les volumes (base, fichiers S3, CA locale : refaire make trust)
	@read -r -p "Supprimer base, fichiers S3 et CA locale ? Tapez 'oui' : " answer; [ "$$answer" = "oui" ] || { echo "Annulé."; exit 1; }
	$(COMPOSE) down -v

ps: ## État des services
	$(COMPOSE) ps

logs: ## Journaux en continu (make logs s=worker pour un seul service)
	$(COMPOSE) logs -f --tail=50 $(s)

shell: ## Shell dans le conteneur app
	$(COMPOSE) exec app bash

# Les variables de phpunit.xml ne l'emportent pas sur celles du conteneur ($_SERVER) : on les impose ici,
# sinon RefreshDatabase viderait la base de développement.
TEST_ENV_COMMON := -e APP_ENV=testing -e DB_URL= -e CACHE_STORE=array -e SESSION_DRIVER=array \
	-e QUEUE_CONNECTION=sync -e MAIL_MAILER=array -e BROADCAST_CONNECTION=null -e BCRYPT_ROUNDS=4 \
	-e APP_MAINTENANCE_DRIVER=file -e AWS_BUCKET=$(AWS_BUCKET)-test \
	-e S3_REQUIRE_VERSIONING=true -e S3_REQUIRED=true -e FRANKENPHP_REQUIRED=true
TEST_ENV := $(TEST_ENV_COMMON) -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory:
# Les tests S3 utilisent le bucket `<AWS_BUCKET>-test` (créé par le service s3), jamais le bucket de développement.
# Base dédiée aux tests Postgres : le garde-fou de tests/TestCase.php exige un nom en _test.
TEST_DB := $(DB_DATABASE)_test

check-bucket:
	@grep -qE '^AWS_BUCKET=.+' .env.docker || { echo "AWS_BUCKET est vide dans .env.docker : le bucket de tests serait « -test »." >&2; exit 1; }

test: env check-bucket ## Pint + Larastan + Pest + lint front + tsc + types générés, dans un conteneur jetable (SQLite en mémoire, S3 de la pile)
	$(COMPOSE) up -d --wait s3
	$(COMPOSE) run --rm --no-deps -e RUN_MIGRATIONS=false $(TEST_ENV) app composer ci:check

test-pg: env check-bucket ## Pest sur Postgres 19 (base dédiée $(TEST_DB), créée si besoin ; la base de dev n'est jamais touchée) + S3 de la pile
	$(COMPOSE) up -d --wait postgres s3
	@$(COMPOSE) exec -T postgres sh -c "psql -U \"\$$POSTGRES_USER\" -d \"\$$POSTGRES_DB\" -tAc \"SELECT 1 FROM pg_database WHERE datname = '$(TEST_DB)'\" | grep -q 1 || createdb -U \"\$$POSTGRES_USER\" $(TEST_DB)"
	$(COMPOSE) run --rm -e RUN_MIGRATIONS=false $(TEST_ENV_COMMON) -e DB_DATABASE=$(TEST_DB) app php artisan test --compact

seed: ## Données fictives de développement (idempotent)
	$(COMPOSE) exec app php artisan db:seed --force

migrate: ## Applique les migrations
	$(COMPOSE) exec app php artisan migrate --force

deps: ## Réinstalle composer et pnpm dans les volumes (après un changement de lockfile)
	$(COMPOSE) run --rm --no-deps -e RUN_MIGRATIONS=false app sh -c 'composer install && pnpm install --frozen-lockfile'

build: ## Reconstruit assets + SSR puis recharge (après un changement front)
	$(COMPOSE) run --rm --no-deps -e RUN_MIGRATIONS=false app pnpm build:ssr
	$(MAKE) --no-print-directory reload

reload: ## Recharge Octane et redémarre worker et ssr (après un changement de code PHP)
	$(COMPOSE) exec app php artisan octane:reload
	$(COMPOSE) restart worker ssr ssr-guest

job-test: ## Envoie un job de test et affiche la ligne de log du worker
	@ref=$$($(COMPOSE) exec -T app php artisan app:queue-smoke-test | awk '{print $$NF}'); \
	echo "Job $$ref envoyé, attente du worker..."; \
	for i in $$(seq 1 20); do \
		if $(COMPOSE) logs --no-log-prefix worker 2>&1 | grep -F "$$ref" | grep -q "processed"; then \
			$(COMPOSE) logs worker 2>&1 | grep -F "$$ref" | tail -3; exit 0; fi; \
		sleep 1; done; \
	echo "Aucun log du worker pour $$ref" >&2; exit 1

check-cookies: ## Vérifie l'isolation des cookies entre hôtes sur la pile en cours (lecture seule, ADR 003)
	@scripts/check-cookie-isolation.sh

urls: ## Affiche les URL locales
	@echo "Back-office  https://$(APP_HOST):$(HTTPS_PORT)"
	@echo "Admin        https://$(ADMIN_HOST):$(HTTPS_PORT)"
	@echo "Site invité  https://<slug>.$(GUEST_DOMAIN):$(HTTPS_PORT)  (ex. https://demo.$(GUEST_DOMAIN):$(HTTPS_PORT))"
	@echo "Mailpit      http://localhost:$(MAILPIT_UI_PORT)"
	@echo "Stockage S3  http://localhost:$(S3_CONSOLE_PORT)  (API S3 : http://localhost:$(S3_API_PORT), bucket $(AWS_BUCKET))"
	@echo "Postgres     localhost:$(POSTGRES_HOST_PORT)  (base $(DB_DATABASE), utilisateur $(DB_USERNAME))"

# Installe la CA locale de Caddy dans le trousseau de session (login) : sans sudo, macOS demande
# la confirmation de l'utilisateur. À lancer par la personne qui possède le Mac, jamais par un agent.
trust: ## Installe la CA locale dans votre trousseau (macOS ; Firefox : importer docker/.local/caddy-root.crt)
	@mkdir -p docker/.local
	$(COMPOSE) cp app:/data/caddy/pki/authorities/local/root.crt docker/.local/caddy-root.crt
	security add-trusted-cert -r trustRoot -k "$$HOME/Library/Keychains/login.keychain-db" docker/.local/caddy-root.crt
	@echo "CA installée. Redémarrez le navigateur si besoin."

untrust: ## Retire la CA locale du trousseau
	security delete-certificate -c "Caddy Local Authority" "$$HOME/Library/Keychains/login.keychain-db"
