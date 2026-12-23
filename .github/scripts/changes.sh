#!/usr/bin/env bash
# Carte des zones de la CI sélective (tâche 6c) : lit la liste des fichiers modifiés sur l'entrée standard
# et écrit `lint=`, `types=`, `tests=`, `bundle=`, `image=`, `tests_front=`, `browser=` (true/false) sur la sortie standard.
# `tests` = suite serveur complète (Postgres, S3), qui contient le groupe Pest `front` ; `tests_front` = au moins le groupe
# `front` (SQLite, tâche 6d) : toujours vrai quand `tests` l'est ; `browser` = tests en vrai navigateur (tests/Browser).
# Règle : en cas de doute le job tourne. Tout fichier inconnu allume tout ; RUN_ALL=true aussi.
# Essai local : git diff --name-only develop... | .github/scripts/changes.sh
set -euo pipefail

lint=false types=false tests=false bundle=false image=false tests_front=false browser=false

all() { lint=true types=true tests=true bundle=true image=true tests_front=true browser=true; }

if [ "${RUN_ALL:-false}" = "true" ]; then
  all
fi

seen=0
while IFS= read -r file || [ -n "$file" ]; do
  [ -z "$file" ] && continue
  seen=1
  case "$file" in
    # CI, dépendances (lockfiles, manifestes, config pnpm) : tout, l'image comprise.
    .github/*|composer.json|composer.lock|package.json|pnpm-lock.yaml|pnpm-workspace.yaml|.npmrc) all ;;
    # Docs et fichiers que oxfmt formate (.md, .json, .yaml) : `lint` seul. Tout autre .md suit la zone de son dossier.
    README.md|CLAUDE.md|CHANGELOG.md|docs/*|.ai/*|renovate.json|release-please-config.json|.release-please-manifest.json) lint=true ;;
    # Outils locaux, lus par aucun job.
    Makefile|.gitleaksignore) ;;
    # Recette de l'image. docker/ et compose*.yaml sont aussi lus par les tests (entrypoint, pile des tests).
    Dockerfile|.dockerignore|.trivyignore) image=true ;;
    docker/*|compose*.yaml) image=true; tests=true; tests_front=true; lint=true ;;
    # Code lu aussi par la génération du front (Wayfinder, types laravel-data) : budget de poids compris.
    app/*|bootstrap/*|config/*|lang/*|routes/*|public/*) lint=true; types=true; tests=true; tests_front=true; bundle=true ;;
    # Tests en navigateur : eux seuls allument `browser` (avec la suite serveur, qui les héberge aussi pour le lint et les types).
    tests/Browser/*) lint=true; types=true; tests=true; tests_front=true; browser=true ;;
    # PHP et tests seuls : rien n'y alimente le build du front.
    database/*|tests/*|artisan|phpunit.xml|phpstan.neon|pint.json|.env.example|.env.docker.example) lint=true; types=true; tests=true; tests_front=true ;;
    # Vues Blade : lues par les tests serveur ; Tailwind les scanne (budget CSS) ; l'écran change (navigateur).
    resources/views/*) tests=true; tests_front=true; bundle=true; browser=true ;;
    # Schéma JSON des blocs : lu à l'exécution par PHP (BlockValidator), généré depuis le front. Les deux côtés.
    resources/blocks/*) lint=true; types=true; tests=true; tests_front=true; bundle=true; browser=true ;;
    # Front et ses outils : pas la suite serveur, mais le groupe Pest `front` (tests PHP qui lisent resources/js ou resources/css,
    # composants Inertia) et les tests en navigateur. Le relevé des tests du groupe est vérifié par tests/Arch/FrontGroupTest.php.
    resources/*|vite.config.ts|tsconfig.json|components.json|bundle-budget.json|scripts/*) lint=true; types=true; bundle=true; tests_front=true; browser=true ;;
    # Inconnu : on lance tout.
    *) all ;;
  esac
done

# Aucun fichier lu (diff vide ou en échec) : on lance tout.
if [ "$seen" -eq 0 ]; then
  all
fi

printf 'lint=%s\ntypes=%s\ntests=%s\nbundle=%s\nimage=%s\ntests_front=%s\nbrowser=%s\n' "$lint" "$types" "$tests" "$bundle" "$image" "$tests_front" "$browser"
