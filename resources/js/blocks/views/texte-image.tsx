import type { texteImage } from '../definitions/texte-image.ts';
import { Paragraphs } from './paragraphs.tsx';
import type { BlockViewProps } from './types.ts';

/**
 * Rendu du bloc « Texte + image ». L'image n'est pas encore résolue (tâche 40 : URL signée de la médiathèque) : le texte
 * occupe seul la section. `data-image-side` porte le côté choisi, que la mise en page de la tâche 40 lira.
 */
export function TexteImageView({
    id,
    props,
}: BlockViewProps<typeof texteImage>) {
    return (
        <section
            aria-labelledby={`${id}-title`}
            data-image-side={props.imageSide}
            className="py-6"
        >
            <h2 id={`${id}-title`} className="text-xl font-semibold">
                {props.title}
            </h2>
            <Paragraphs text={props.body} />
        </section>
    );
}
