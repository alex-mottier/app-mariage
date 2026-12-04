import { z } from 'zod';
import { defineBlock } from '../define-block.ts';
import { ALIGNS, HEADING_LEVELS } from '../content-tokens.ts';

/** Bloc libre « Titre » : un intertitre, de niveau 2 ou 3. */
export const titre = defineBlock({
    type: 'titre',
    version: 1,
    labelKey: 'blocks.titre.label',
    shape: {
        text: z
            .string()
            .min(1)
            .max(200)
            .meta({ 'x-label': 'blocks.titre.text' }),
        level: z.enum(HEADING_LEVELS).meta({
            'x-label': 'blocks.titre.level',
            'x-options': 'blocks.level',
        }),
        align: z.enum(ALIGNS).meta({
            'x-label': 'blocks.common.align',
            'x-options': 'blocks.align',
        }),
    },
    defaults: { text: 'Titre', level: 'h2', align: 'left' },
});
