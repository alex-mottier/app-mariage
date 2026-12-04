import { z } from 'zod';
import { defineBlock, richText } from '../define-block.ts';

/** Bloc « Histoire » : le récit du couple, du texte à paragraphes. */
export const histoire = defineBlock({
    type: 'histoire',
    version: 1,
    labelKey: 'blocks.histoire.label',
    shape: {
        title: z
            .string()
            .min(1)
            .max(120)
            .meta({ 'x-label': 'blocks.common.title' }),
        body: richText(5000, 'blocks.histoire.body'),
    },
    defaults: { title: 'Notre histoire', body: '' },
});
