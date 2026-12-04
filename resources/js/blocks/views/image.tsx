import type { image } from '../definitions/image.ts';
import type { BlockViewProps } from './types.ts';

/**
 * Rendu du bloc libre « Image ». L'image n'est pas encore résolue (tâche 40 : URL signée de la médiathèque) : le cadre
 * porte l'identifiant et le texte alternatif, que cette tâche lira.
 */
export function ImageView({ props }: BlockViewProps<typeof image>) {
    return (
        <figure
            data-media={props.mediaId}
            aria-label={props.alt || undefined}
        />
    );
}
