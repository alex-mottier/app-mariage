import { defineBlock, type BlockDefinition } from '../define-block.ts';
import { containerDefaults, containerShape } from '../layout.ts';

/**
 * « Sous-section » : une colonne de section peut en contenir une, découpée à son tour en colonnes qui ne contiennent que
 * des blocs. Ce sont les seuls blocs acceptés dans ses colonnes : une sous-section dans une sous-section est refusée par
 * construction (3 niveaux au plus, ADR 005), côté Zod comme côté schéma JSON.
 */
export function defineSousSection(leaves: readonly BlockDefinition[]) {
    return defineBlock({
        type: 'sous-section',
        version: 1,
        labelKey: 'blocks.sous-section.label',
        shape: containerShape(leaves),
        defaults: containerDefaults('1-1'),
    });
}
