#!/usr/bin/env node
// S18 : refuse toute contrainte non exacte (^, ~, >, <, *, |, x, latest) dans package.json et composer.json.
// Seule exception : la contrainte de plateforme `php` de composer.json.
import { readFileSync } from 'node:fs';

const exact = /^(npm:@?[^@]+@)?v?\d+\.\d+\.\d+(-[\w.]+)?$/;
const problems = [];

const check = (file, sections, skip = []) => {
    const json = JSON.parse(readFileSync(file, 'utf8'));
    for (const section of sections) {
        for (const [name, version] of Object.entries(json[section] ?? {})) {
            if (!skip.includes(name) && !exact.test(version)) {
                problems.push(
                    `${file} ${section} ${name}: "${version}" (version exacte attendue)`,
                );
            }
        }
    }
};

check('package.json', [
    'dependencies',
    'devDependencies',
    'optionalDependencies',
    'peerDependencies',
]);
check('composer.json', ['require', 'require-dev'], ['php']);

if (problems.length > 0) {
    console.error(problems.join('\n'));
    process.exit(1);
}
console.log('OK : toutes les contraintes sont des versions exactes.');
