import { defineBlock, type BlockDefinition } from '../define-block.ts';
import { containerDefaults, containerShape } from '../layout.ts';

/**
 * « Section » : une bande de la page, de 1 à 4 colonnes. Une colonne contient des blocs ou une sous-section. La page est
 * une pile verticale de sections : c'est le seul type admis à la racine du document.
 */
export function defineSection(
    leaves: readonly BlockDefinition[],
    sousSection: BlockDefinition,
) {
    return defineBlock({
        type: 'section',
        version: 1,
        labelKey: 'blocks.section.label',
        shape: containerShape([...leaves, sousSection]),
        defaults: containerDefaults('1'),
    });
}
