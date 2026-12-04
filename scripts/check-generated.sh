#!/bin/sh
# Fails when a committed generated file is stale: the TypeScript types generated from PHP (laravel-data, enums) and
# the JSON Schema of the site blocks generated from the Zod definitions (ADR 005).
# Regenerates into resources/js/generated, then compares with the copy taken before. The regenerated
# files stay in place so the fix is simply to commit them (or run `composer types`).
# Wayfinder output (routes, actions) is not versioned: `pnpm types:check` regenerates it every time.
set -eu

dir=resources/js/generated
before=$(mktemp -d)
trap 'rm -rf "$before"' EXIT

mkdir -p "$dir"
cp -R "$dir/." "$before/"

# The transformer skips files whose source hash matches its manifest, so a hand-edited output would go
# unnoticed: start from an empty directory to force a full regeneration.
find "$dir" -type f -delete

if ! php artisan typescript:transform --no-interaction --quiet; then
    # Put the previous files back so a failed run never leaves the directory empty.
    find "$dir" -type f -delete
    cp -R "$before/." "$dir/"
    echo "TypeScript type generation failed; $dir restored." >&2
    exit 1
fi

if ! diff -ru "$before" "$dir"; then
    echo >&2
    echo "Generated TypeScript types are out of date: run 'composer types' and commit $dir." >&2
    exit 1
fi

echo "Generated TypeScript types are up to date."

# JSON Schema des blocs du site : régénéré depuis resources/js/blocks, comparé au fichier versionné.
if ! node scripts/generate-block-schemas.mjs --check; then
    echo "Block JSON Schema is out of date: run 'pnpm blocks:schemas' and commit resources/blocks." >&2
    exit 1
fi
