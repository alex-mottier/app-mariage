import { z } from 'zod';
import { defineBlock } from '../define-block.ts';

/**
 * Bloc « Répondre » : l'invitation à répondre (RSVP). Le texte est éditorial ; la date limite et son état (ouvert ou clos)
 * viennent du fournisseur `rsvp_deadline` (PHP), seulement pour un foyer reconnu.
 */
export const repondre = defineBlock({
    type: 'repondre',
    version: 1,
    labelKey: 'blocks.repondre.label',
    shape: {
        title: z
            .string()
            .min(1)
            .max(120)
            .meta({ 'x-label': 'blocks.common.title' }),
        intro: z.string().max(500).meta({
            'x-label': 'blocks.repondre.intro',
            'x-widget': 'textarea',
        }),
        buttonLabel: z
            .string()
            .min(1)
            .max(60)
            .meta({ 'x-label': 'blocks.repondre.buttonLabel' }),
    },
    defaults: {
        title: 'Répondre à l’invitation',
        intro: '',
        buttonLabel: 'Répondre',
    },
    dataProvider: 'rsvp_deadline',
    data: z.strictObject({
        deadline: z.string().nullable(),
        open: z.boolean(),
    }),
});
