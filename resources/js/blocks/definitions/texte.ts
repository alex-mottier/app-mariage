import { z } from 'zod';
import { defineBlock, richText } from '../define-block.ts';
import { ALIGNS } from '../content-tokens.ts';

/** Bloc libre « Texte » : des paragraphes, sans titre. */
export const texte = defineBlock({
    type: 'texte',
    version: 1,
    labelKey: 'blocks.texte.label',
    shape: {
        body: richText(5000, 'blocks.texte.body'),
        align: z.enum(ALIGNS).meta({
            'x-label': 'blocks.common.align',
            'x-options': 'blocks.align',
        }),
    },
    defaults: { body: '', align: 'left' },
});
