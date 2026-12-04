import { z } from 'zod';
import { defineBlock, richText } from '../define-block.ts';

/** Bloc « Infos » : informations pratiques (accès, hébergement, dress code…), une liste de rubriques titrées. */
export const infos = defineBlock({
    type: 'infos',
    version: 1,
    labelKey: 'blocks.infos.label',
    shape: {
        title: z
            .string()
            .min(1)
            .max(120)
            .meta({ 'x-label': 'blocks.common.title' }),
        items: z
            .array(
                z.strictObject({
                    label: z
                        .string()
                        .min(1)
                        .max(120)
                        .meta({ 'x-label': 'blocks.infos.itemLabel' }),
                    text: richText(2000, 'blocks.infos.itemText'),
                }),
            )
            .max(20)
            .meta({ 'x-label': 'blocks.infos.items' }),
    },
    defaults: { title: 'Infos pratiques', items: [] },
});
