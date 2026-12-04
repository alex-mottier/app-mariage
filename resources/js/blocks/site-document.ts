/**
 * Document de site : `{ "fr": DonnéesPuck }`, une langue par clé (Puck n'édite qu'une langue à la fois). Les
 * `DonnéesPuck` sont le format natif de Puck : `content` (liste de `{ type, props }`), `root`, `zones`.
 * Le JSON Schema de ce module est généré (`pnpm blocks:schemas`), versionné, et rejoué par PHP.
 */
import { z } from 'zod';
import { SCHEMA_VERSION, type BlockDefinition } from './define-block.ts';
import { blockDefinitions } from './registry.ts';

/** Langues admises, liste FERMÉE : toute autre clé (`zz`, `__proto__`…) est refusée par le schéma, côté Zod comme côté PHP. */
export const LOCALES = ['fr', 'en', 'de', 'it'] as const;
export type Locale = (typeof LOCALES)[number];

export const DEFAULT_LOCALE: Locale = 'fr';

export function isLocale(value: string): value is Locale {
    return (LOCALES as readonly string[]).includes(value);
}

function blockInstance(definition: BlockDefinition) {
    return z
        .strictObject({
            type: z.literal(definition.type),
            props: definition.props,
        })
        .meta({
            'x-block': {
                type: definition.type,
                version: definition.version,
                ...(definition.dataProvider === undefined
                    ? {}
                    : { dataProvider: definition.dataProvider }),
            },
        });
}

export function puckDataSchema(
    definitions: readonly BlockDefinition[] = blockDefinitions,
) {
    const [first, ...rest] = definitions.map(blockInstance);

    if (first === undefined) {
        throw new Error('At least one block definition is required.');
    }

    return z.strictObject({
        root: z.strictObject({
            props: z.strictObject({ title: z.string().max(200).optional() }),
        }),
        content: z
            .array(z.discriminatedUnion('type', [first, ...rest]))
            .max(100),
        // Pas de zones imbriquées en phase 1 (sections à plat) ; la clé existe car Puck l'écrit.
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
    });

    return {
        // Liste fermée des langues, dite aussi par `propertyNames` (en plus de `additionalProperties: false`).
        propertyNames: { enum: [...LOCALES] },
        $id: `https://app-mariage.invalid/schemas/site-document/v${SCHEMA_VERSION}.json`,
        'x-schemaVersion': SCHEMA_VERSION,
        ...schema,
    };
}
