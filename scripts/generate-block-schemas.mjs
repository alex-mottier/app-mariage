#!/usr/bin/env node
// Génère le JSON Schema du document de site depuis les définitions Zod des blocs (ADR 005, tâche 17).
// Source : resources/js/blocks (Zod seulement, chargé par Node sans compilation : imports relatifs en `.ts`).
// Sortie versionnée : resources/blocks/site-document.schema.json, relue par PHP (Support/Blocks/BlockValidator).
// Usage : node scripts/generate-block-schemas.mjs           écrit le fichier
//         node scripts/generate-block-schemas.mjs --check   échoue (code 1) si le fichier versionné n'est pas à jour
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import { renderSiteDocumentSchema } from '../resources/js/blocks/schema-file.ts';

const output = 'resources/blocks/site-document.schema.json';
const expected = renderSiteDocumentSchema();

if (process.argv.includes('--check')) {
    const current = existsSync(output) ? readFileSync(output, 'utf8') : null;

    if (current !== expected) {
        console.error(
            `${output} is out of date: run "pnpm blocks:schemas" and commit it.`,
        );
        process.exit(1);
    }

    console.log(`${output} is up to date.`);
} else {
    mkdirSync(dirname(output), { recursive: true });
    writeFileSync(output, expected);
    console.log(`${output} written.`);
}
