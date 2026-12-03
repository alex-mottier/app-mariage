#!/usr/bin/env node
// Budget de poids des entrées Vite (tâche 6, perf du site invité : 4G, entrée légère).
// Lit bundle-budget.json et public/build/manifest.json (donc après `pnpm build`).
// Poids = JS gzip de l'entrée et de ses imports statiques (les imports dynamiques, chargés à la demande, sont exclus)
// + CSS gzip associé. Échec (code 1) si un seuil est dépassé, si une entrée requise manque du manifeste.
// Usage : node scripts/check-bundle-budget.mjs [--config <fichier>] [--manifest <fichier>]
import { readFileSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { gzipSync } from 'node:zlib';

const args = process.argv.slice(2);
const option = (name, fallback) => {
    const index = args.indexOf(name);
    return index === -1 ? fallback : args[index + 1];
};
const configPath = option('--config', 'bundle-budget.json');
const manifestPath = option('--manifest', 'public/build/manifest.json');

if (!existsSync(manifestPath)) {
    console.error(
        `Manifeste Vite introuvable (${manifestPath}) : lancer pnpm build d'abord.`,
    );
    process.exit(2);
}

const config = JSON.parse(readFileSync(configPath, 'utf8'));
const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const buildDir = dirname(manifestPath);
const gzipBytes = (file) =>
    gzipSync(readFileSync(join(buildDir, file)), { level: 9 }).length;
const kb = (bytes) => (bytes / 1000).toFixed(1);

/** Parcourt l'entrée et ses imports statiques ; renvoie les fichiers JS et CSS concernés. */
function collect(entry) {
    const js = new Set();
    const css = new Set();
    const visit = (key) => {
        const chunk = manifest[key];
        if (!chunk || js.has(chunk.file)) {
            return;
        }
        js.add(chunk.file);
        (chunk.css ?? []).forEach((file) => css.add(file));
        (chunk.imports ?? []).forEach(visit);
    };
    visit(entry);
    return { js: [...js], css: [...css] };
}

let failed = false;

for (const [entry, budget] of Object.entries(config.entries)) {
    if (!manifest[entry]) {
        if (budget.optional) {
            console.log(
                `SKIP  ${entry} : absente du manifeste (optionnelle, contrôlée dès qu'elle existe)`,
            );
            continue;
        }
        console.error(
            `FAIL  ${entry} : absente du manifeste Vite (entrée renommée ou supprimée ?)`,
        );
        failed = true;
        continue;
    }

    const { js, css } = collect(entry);
    // Une entrée CSS (resources/css/app.css) a son propre fichier : elle compte dans le CSS si elle est listée.
    const cssEntries = (budget.cssEntries ?? []).flatMap((key) =>
        manifest[key] ? [manifest[key].file] : [],
    );
    const cssFiles = [...new Set([...css, ...cssEntries])];

    const measures = [
        [
            'JS',
            js.reduce((sum, file) => sum + gzipBytes(file), 0),
            budget.maxJsGzipKb,
        ],
        [
            'CSS',
            cssFiles.reduce((sum, file) => sum + gzipBytes(file), 0),
            budget.maxCssGzipKb,
        ],
    ];

    for (const [label, size, max] of measures) {
        const ok = size <= max * 1000;
        failed ||= !ok;
        console.log(
            `${ok ? 'OK   ' : 'FAIL '} ${entry} ${label} gzip : ${kb(size)} kB / budget ${max} kB`,
        );
    }
}

process.exit(failed ? 1 : 0);
