import { z } from 'zod';
import { defineBlock } from '../define-block.ts';

/** Bloc libre « Image » : une image de la médiathèque par identifiant (jamais une URL libre) ; affichée avec la tâche 40. */
export const image = defineBlock({
    type: 'image',
    version: 1,
    labelKey: 'blocks.image.label',
    shape: {
        mediaId: z
            .uuid()
            .optional()
            .meta({ 'x-label': 'blocks.image.mediaId' }),
        alt: z.string().max(200).meta({ 'x-label': 'blocks.image.alt' }),
    },
    defaults: { alt: '' },
});
