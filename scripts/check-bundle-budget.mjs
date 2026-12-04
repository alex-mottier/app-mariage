#!/usr/bin/env node
// Budget de poids des entrées Vite (tâche 6, perf du site invité : 4G, entrée légère).
// Lit bundle-budget.json et public/build/manifest.json (donc après `pnpm build`).
// Trois mesures par entrée : entrée seule (imports statiques) ; total (statiques + dynamiques, pages comprises) ;
// page la plus lourde (entrée + page + ses imports statiques) ; plus le CSS de l'entrée, tout en gzip. Échec (code 1) si un seuil est dépassé, si une entrée requise manque du manifeste.
// `optional: true` ignore une entrée absente du manifeste ; `requirePages: true` exige au moins une page dynamique.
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

/** Parcourt un chunk et ses imports (statiques, et dynamiques si demandé) ; renvoie les fichiers JS et CSS. */
function collect(entry, { dynamic = false, skip = [] } = {}) {
    const js = new Set();
    const css = new Set();
    const seen = new Set();
    const visit = (key) => {
        const chunk = manifest[key];
        if (!chunk || seen.has(key) || skip.includes(key)) {
            return;
        }
        seen.add(key);
        js.add(chunk.file);
        (chunk.css ?? []).forEach((file) => css.add(file));
        (chunk.imports ?? []).forEach(visit);
        if (dynamic) {
            (chunk.dynamicImports ?? []).forEach(visit);
        }
    };
    visit(entry);
    return { js: [...js], css: [...css] };
}

const sum = (files) =>
    files.reduce((total, file) => total + gzipBytes(file), 0);

let failed = false;
const report = (entry, label, size, max) => {
    if (max === undefined) {
        return;
    }
    const ok = size <= max * 1000;
    failed ||= !ok;
    console.log(
        `${ok ? 'OK   ' : 'FAIL '} ${entry} ${label} : ${kb(size)} kB / budget ${max} kB`,
    );
};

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

    const initial = collect(entry);
    // Une entrée CSS (resources/css/app.css) a son propre fichier : elle compte dans le CSS si elle est listée.
    const cssEntries = (budget.cssEntries ?? []).flatMap((key) =>
        manifest[key] ? [manifest[key].file] : [],
    );
    const initialCss = [...new Set([...initial.css, ...cssEntries])];

    // 1. Entrée seule (imports statiques) : le poids chargé avant toute page.
    report(
        entry,
        'JS gzip, entrée (imports statiques)',
        sum(initial.js),
        budget.maxJsGzipKb,
    );
    report(entry, 'CSS gzip, entrée', sum(initialCss), budget.maxCssGzipKb);

    // 2. Total : l'entrée et tous ses chunks, statiques et dynamiques (pages comprises), SAUF les « gros chunks » à la
    // demande (`heavyChunks`, ex. l'éditeur Puck) : ils ont leur propre budget, ci-dessous.
    const heavy = Object.entries(budget.heavyChunks ?? {});
    const all = collect(entry, {
        dynamic: true,
        skip: heavy.map(([key]) => key),
    });
    report(
        entry,
        'JS gzip, total hors gros chunks (statiques et dynamiques)',
        sum(all.js),
        budget.maxTotalJsGzipKb,
    );

    // 2 bis. Gros chunk à la demande : lui et ses imports statiques (hors ce que l'entrée charge déjà), puis son graphe
    // dynamique complet. Une clé absente du manifeste échoue : le budget ne doit pas passer vert sans rien mesurer.
    for (const [key, limits] of heavy) {
        if (!manifest[key]) {
            console.error(
                `FAIL  ${entry} : gros chunk ${key} absent du manifeste Vite`,
            );
            failed = true;
            continue;
        }
        const already = new Set(initial.js);
        const own = collect(key).js.filter((file) => !already.has(file));
        const graph = collect(key, { dynamic: true }).js.filter(
            (file) => !already.has(file),
        );
        report(
            entry,
            `JS gzip, chunk ${key} et imports statiques`,
            sum(own),
            limits.maxChunkJsGzipKb,
        );
        report(
            entry,
            `JS gzip, ${key} graphe dynamique complet`,
            sum(graph),
            limits.maxGraphJsGzipKb,
        );
    }

    // `requirePages` : une entrée Inertia sans aucun import dynamique ne mesure aucune page (glob de pages cassé,
    // page déplacée hors du dossier de l'entrée) : le budget passerait vert sans rien contrôler (relecture tâche 6, A1).
    if (budget.requirePages && !(manifest[entry].dynamicImports ?? []).length) {
        console.error(
            `FAIL  ${entry} : aucune page chargée dynamiquement (requirePages) : le budget ne mesurerait aucune page`,
        );
        failed = true;
    }

    // 3. Page la plus lourde : entrée + page + les imports statiques de la page (ce que le navigateur télécharge).
    let heaviest = { size: 0, page: '(aucune page dynamique)' };
    for (const page of manifest[entry].dynamicImports ?? []) {
        const files = new Set([...initial.js, ...collect(page).js]);
        const size = sum([...files]);
        if (size > heaviest.size) {
            heaviest = { size, page };
        }
    }
    report(
        entry,
        `JS gzip, page la plus lourde (${heaviest.page})`,
        heaviest.size,
        budget.maxPageJsGzipKb,
    );
}

process.exit(failed ? 1 : 0);
