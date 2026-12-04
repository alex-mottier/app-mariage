import { z } from 'zod';
import { defineBlock } from '../define-block.ts';

/**
 * Bloc « Répondre » : l'invitation à répondre (RSVP). Le texte est éditorial ; la date limite et l'état de la réponse
 * du foyer viendront d'un fournisseur de données (tâches 32 et 38).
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
});
