const GENERATED = /\/resources\/js\/(routes|actions)\//;
const DEFINITION_URL = /\burl: ('\/\/[^']*')/g;

/**
 * Enveloppe chaque `url: '//hôte/chemin'` des fichiers générés par Wayfinder dans `withCurrentPort()` (source unique de
 * toutes les URL : `definition.url`). Les fichiers générés sont ignorés par git et réécrits à chaque génération : on
 * les adapte donc à la compilation plutôt que de les éditer.
 */
export function wrapGeneratedUrls(code: string, id: string): string | null {
    if (!GENERATED.test(id.split('?')[0]) || !code.includes("url: '//")) {
        return null;
    }

    const wrapped = code.replace(DEFINITION_URL, 'url: withCurrentPort($1)');

    return `import { withCurrentPort } from '@/lib/host-port';\n${wrapped}`;
}

export const wayfinderCurrentPort = {
    name: 'wayfinder-current-port',
    enforce: 'pre' as const,
    transform(code: string, id: string) {
        const result = wrapGeneratedUrls(code, id);

        return result === null ? null : { code: result, map: null };
    },
};
