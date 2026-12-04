/**
 * Document de site : `{ "fr": DonnéesPuck }`, une langue par clé (Puck n'édite qu'une langue à la fois). Les
 * `DonnéesPuck` sont le format natif de Puck : `content` (liste de `{ type, props }`), `root`, `zones`. À la racine, uniquement des sections ; les colonnes (champs `slot`) sont dans les props.
 * Le JSON Schema de ce module est généré (`pnpm blocks:schemas`), versionné, et rejoué par PHP.
 */
import { z } from 'zod';
import {
    SCHEMA_VERSION,
    blockInstanceSchema,
    type BlockDefinition,
} from './define-block.ts';
import { blockDefinitions } from './registry.ts';

/** Langues admises, liste FERMÉE : toute autre clé (`zz`, `__proto__`…) est refusée par le schéma, côté Zod comme côté PHP. */
export const LOCALES = ['fr', 'en', 'de', 'it'] as const;
export type Locale = (typeof LOCALES)[number];

export const DEFAULT_LOCALE: Locale = 'fr';

export function isLocale(value: string): value is Locale {
    return (LOCALES as readonly string[]).includes(value);
}

export function puckDataSchema(
    definitions: readonly BlockDefinition[] = blockDefinitions,
) {
    const section = definitions.find(
        (definition) => definition.type === 'section',
    );

    if (section === undefined) {
        throw new Error('The "section" block definition is required.');
    }

    return z.strictObject({
        root: z.strictObject({
            props: z.strictObject({ title: z.string().max(200).optional() }),
        }),
        // La racine ne contient que des sections ; les blocs sont dans leurs colonnes (champs `slot`, donc dans les props).
        content: z.array(blockInstanceSchema(section)).max(50),
        // Les colonnes sont des champs `slot` : `zones` reste vide ; la clé existe car Puck l'écrit.
        zones: z.strictObject({}),
    });
}

export function siteDocumentSchema(
    definitions: readonly BlockDefinition[] = blockDefinitions,
) {
    const puckData = puckDataSchema(definitions);

    return z.strictObject({
        fr: puckData,
        en: puckData.optional(),
        de: puckData.optional(),
        it: puckData.optional(),
    });
}

export type SiteDocument = z.output<ReturnType<typeof siteDocumentSchema>>;
export type PuckData = z.output<ReturnType<typeof puckDataSchema>>;

/**
 * JSON Schema (draft 2020-12) du document, généré depuis les définitions. Déterministe : trié, sans date.
 * `x-schemaVersion` et `$id` portent la version ; PHP lit `x-block` pour choisir le fournisseur de données.
 */
export function generateSiteDocumentJsonSchema(
    definitions: readonly BlockDefinition[] = blockDefinitions,
): Record<string, unknown> {
    const schema = z.toJSONSchema(siteDocumentSchema(definitions), {
        target: 'draft-2020-12',
        io: 'input',
        // Un objet réutilisé (un bloc dans plusieurs colonnes, les données d'une langue) n'est écrit qu'une fois : `$ref`.
        reused: 'ref',
    });

    return {
        // Liste fermée des langues, dite aussi par `propertyNames` (en plus de `additionalProperties: false`).
        propertyNames: { enum: [...LOCALES] },
        $id: `https://app-mariage.invalid/schemas/site-document/v${SCHEMA_VERSION}.json`,
        'x-schemaVersion': SCHEMA_VERSION,
        ...schema,
    };
}
