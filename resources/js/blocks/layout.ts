/**
 * Champs de mise en page d'une section et d'une sous-section : réglages en jetons (`layout-tokens.ts`) et quatre colonnes,
 * chacune un champ `slot` de Puck (les blocs sont stockés DANS les props du conteneur, donc `zones` reste vide). Zod seulement.
 */
import { z } from 'zod';
import { blockInstanceSchema, type BlockDefinition } from './define-block.ts';
import {
    BACKGROUNDS,
    COLUMN_KEYS,
    GAPS,
    LAYOUTS,
    type Layout,
    MOBILE_ORDERS,
    SPACES,
    WIDTHS,
} from './layout-tokens.ts';

/** Nombre maximal de blocs par colonne : borne la taille du document et du rendu. */
const MAX_BLOCKS_PER_COLUMN = 50;

export function containerShape(allowed: readonly BlockDefinition[]) {
    const [first, ...rest] = allowed.map(blockInstanceSchema);

    if (first === undefined) {
        throw new Error('A container needs at least one allowed block.');
    }

    // Un seul objet `union`, partagé par les quatre colonnes : une seule copie dans le JSON Schema (`$ref`).
    const accepted = z.discriminatedUnion('type', [
        first as unknown as z.ZodObject,
        ...(rest as unknown as z.ZodObject[]),
    ]);
    const allow = allowed.map((definition) => definition.type);
    const column = (index: number) =>
        z
            .array(accepted)
            .max(MAX_BLOCKS_PER_COLUMN)
            .meta({
                'x-label': `blocks.column.${index + 1}`,
                'x-widget': 'slot',
                'x-allow': allow,
            });

    return {
        name: z.string().max(80).meta({ 'x-label': 'blocks.container.name' }),
        layout: z.enum(LAYOUTS).meta({
            'x-label': 'blocks.container.layout',
            'x-options': 'blocks.layout',
        }),
        gap: z.enum(GAPS).meta({
            'x-label': 'blocks.container.gap',
            'x-options': 'blocks.gap',
        }),
        spaceBefore: z.enum(SPACES).meta({
            'x-label': 'blocks.container.spaceBefore',
            'x-options': 'blocks.space',
        }),
        spaceAfter: z.enum(SPACES).meta({
            'x-label': 'blocks.container.spaceAfter',
            'x-options': 'blocks.space',
        }),
        background: z.enum(BACKGROUNDS).meta({
            'x-label': 'blocks.container.background',
            'x-options': 'blocks.background',
        }),
        // Image de la médiathèque par identifiant, jamais une URL libre (comme `texte-image`) : tâche 40.
        backgroundMedia: z
            .uuid()
            .optional()
            .meta({ 'x-label': 'blocks.container.backgroundMedia' }),
        width: z.enum(WIDTHS).meta({
            'x-label': 'blocks.container.width',
            'x-options': 'blocks.width',
        }),
        mobileOrder: z.enum(MOBILE_ORDERS).meta({
            'x-label': 'blocks.container.mobileOrder',
            'x-options': 'blocks.mobileOrder',
        }),
        column1: column(0),
        column2: column(1),
        column3: column(2),
        column4: column(3),
    } satisfies z.ZodRawShape;
}

export function containerDefaults(layout: Layout) {
    return {
        name: '',
        layout,
        gap: 'md' as const,
        spaceBefore: 'md' as const,
        spaceAfter: 'md' as const,
        background: 'none' as const,
        width: 'centered' as const,
        mobileOrder: 'normal' as const,
        column1: [],
        column2: [],
        column3: [],
        column4: [],
    };
}

export { COLUMN_KEYS };
