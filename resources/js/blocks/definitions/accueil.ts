import { z } from 'zod';
import { defineBlock } from '../define-block.ts';

/** Bloc « Accueil » : l'en-tête du site (titre et phrase d'accueil). La date et les prénoms viendront du mariage (tâche 38). */
export const accueil = defineBlock({
    type: 'accueil',
    version: 1,
    labelKey: 'blocks.accueil.label',
    shape: {
        title: z
            .string()
            .min(1)
            .max(120)
            .meta({ 'x-label': 'blocks.common.title' }),
        subtitle: z
            .string()
            .max(200)
            .meta({ 'x-label': 'blocks.accueil.subtitle' }),
    },
    defaults: { title: 'Notre mariage', subtitle: '' },
});
