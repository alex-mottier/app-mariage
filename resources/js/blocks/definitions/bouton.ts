import { z } from 'zod';
import { defineBlock, safeUrl } from '../define-block.ts';
import { BUTTON_STYLES } from '../content-tokens.ts';

/** Bloc libre « Bouton » : un lien `https:` ou `mailto:` (S4) ; sans lien valide, le bouton n'est pas affiché. */
export const bouton = defineBlock({
    type: 'bouton',
    version: 1,
    labelKey: 'blocks.bouton.label',
    shape: {
        label: z
            .string()
            .min(1)
            .max(60)
            .meta({ 'x-label': 'blocks.bouton.text' }),
        url: safeUrl().meta({ 'x-label': 'blocks.bouton.url' }),
        variant: z.enum(BUTTON_STYLES).meta({
            'x-label': 'blocks.bouton.variant',
            'x-options': 'blocks.variant',
        }),
    },
    defaults: { label: 'En savoir plus', url: '', variant: 'solid' },
});
