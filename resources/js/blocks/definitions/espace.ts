import { z } from 'zod';
import { defineBlock } from '../define-block.ts';
import { SPACER_SIZES } from '../content-tokens.ts';

/** Bloc libre « Espace » : un vide vertical, sur l'échelle de jetons. */
export const espace = defineBlock({
    type: 'espace',
    version: 1,
    labelKey: 'blocks.espace.label',
    shape: {
        size: z.enum(SPACER_SIZES).meta({
            'x-label': 'blocks.espace.size',
            'x-options': 'blocks.space',
        }),
    },
    defaults: { size: 'md' },
});
