import { z } from 'zod';
import { defineBlock, richText } from '../define-block.ts';

/**
 * Bloc « Texte + image » : un texte à côté d'une image de la médiathèque. L'image est désignée par son identifiant
 * (jamais une URL libre : aucune requête vers un tiers, conformité C) ; le choix dans la médiathèque et l'URL signée
 * arrivent avec les téléversements (tâche 40), d'ici là le bloc s'affiche sans image.
 */
export const texteImage = defineBlock({
    type: 'texte-image',
    version: 1,
    labelKey: 'blocks.texte-image.label',
    shape: {
        title: z
            .string()
            .min(1)
            .max(120)
            .meta({ 'x-label': 'blocks.common.title' }),
        body: richText(3000, 'blocks.texte-image.body'),
        mediaId: z
            .uuid()
            .optional()
            .meta({ 'x-label': 'blocks.texte-image.mediaId' }),
        imageSide: z
            .enum(['left', 'right'])
            .meta({ 'x-label': 'blocks.texte-image.imageSide' }),
    },
    defaults: { title: 'À propos', body: '', imageSide: 'right' },
});
