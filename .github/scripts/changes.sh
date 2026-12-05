#!/usr/bin/env bash
# Carte des zones de la CI sélective (tâche 6c) : lit la liste des fichiers modifiés sur l'entrée standard
# et écrit `lint=`, `types=`, `tests=`, `bundle=`, `image=` (true/false) sur la sortie standard.
# Règle : en cas de doute le job tourne. Tout fichier inconnu allume tout ; RUN_ALL=true aussi.
# Essai local : git diff --name-only develop... | .github/scripts/changes.sh
set -euo pipefail

lint=false types=false tests=false bundle=false image=false

all() { lint=true types=true tests=true bundle=true image=true; }

if [ "${RUN_ALL:-false}" = "true" ]; then
  all
fi

seen=0
while IFS= read -r file; do
  [ -z "$file" ] && continue
  seen=1
  case "$file" in
    # CI, dépendances (lockfiles, manifestes, config pnpm) : tout, l'image comprise.
    .github/*|composer.json|composer.lock|package.json|pnpm-lock.yaml|pnpm-workspace.yaml|.npmrc) all ;;
    # Docs seules : aucun job de code (pr-title, gitleaks et audit tournent toujours).
    *.md|docs/*|.ai/*) ;;
    # Réglages de bots et outils locaux, lus par aucun job.
    Makefile|renovate.json|release-please-config.json|.release-please-manifest.json|.gitleaksignore) ;;
    # Recette de l'image. docker/ et compose*.yaml sont aussi lus par les tests (entrypoint, pile des tests).
    Dockerfile|.dockerignore|.trivyignore) image=true ;;
    docker/*|compose*.yaml) image=true; tests=true ;;
    # Code lu aussi par la génération du front (Wayfinder, types laravel-data) : budget de poids compris.
    app/*|bootstrap/*|config/*|lang/*|routes/*|public/*) lint=true; types=true; tests=true; bundle=true ;;
    # PHP et tests seuls : rien n'y alimente le build du front.
    database/*|tests/*|artisan|phpunit.xml|phpstan.neon|pint.json|.env.example|.env.docker.example) lint=true; types=true; tests=true ;;
    # Vues Blade : lues par les tests, hors lint et build.
    resources/views/*) tests=true ;;
    # Front et ses outils. Pest lit resources/js, resources/css et le schéma des blocs (isolation des entrées, i18n).
    resources/*|vite.config.ts|tsconfig.json|components.json|bundle-budget.json|scripts/*) lint=true; types=true; tests=true; bundle=true ;;
    # Inconnu : on lance tout.
    *) all ;;
  esac
done

# Aucun fichier lu (diff vide ou en échec) : on lance tout.
if [ "$seen" -eq 0 ]; then
  all
fi

printf 'lint=%s\ntypes=%s\ntests=%s\nbundle=%s\nimage=%s\n' "$lint" "$types" "$tests" "$bundle" "$image"
