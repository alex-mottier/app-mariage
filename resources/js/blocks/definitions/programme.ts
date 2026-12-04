import { z } from 'zod';
import { defineBlock, safeUrl } from '../define-block.ts';

/**
 * Bloc « Programme » : les événements auxquels le FOYER est invité (pas tous ceux du mariage). Le contenu éditorial est
 * dans le document ; la liste d'événements vient du fournisseur `household_events` (PHP), jamais du document.
 */
export const programme = defineBlock({
    type: 'programme',
    version: 1,
    labelKey: 'blocks.programme.label',
    shape: {
        title: z
            .string()
            .min(1)
            .max(120)
            .meta({ 'x-label': 'blocks.programme.title' }),
        intro: z.string().max(500).meta({
            'x-label': 'blocks.programme.intro',
            'x-widget': 'textarea',
        }),
        showVenues: z
            .boolean()
            .meta({ 'x-label': 'blocks.programme.showVenues' }),
        mapUrl: safeUrl().meta({ 'x-label': 'blocks.programme.mapUrl' }),
    },
    defaults: { title: 'Programme', intro: '', showVenues: true, mapUrl: '' },
    dataProvider: 'household_events',
    data: z.strictObject({
        timezone: z.string(),
        events: z.array(
            z.strictObject({
                id: z.string(),
                name: z.string(),
                startsAt: z.string(),
                endsAt: z.string().nullable(),
                venueName: z.string(),
                venueAddress: z.string(),
            }),
        ),
    }),
});
