import type { texte } from '../definitions/texte.ts';
import { ALIGN_CLASS } from './align.ts';
import { Paragraphs } from './paragraphs.tsx';
import type { BlockViewProps } from './types.ts';

/** Rendu du bloc libre « Texte » : un paragraphe par ligne vide. */
export function TexteView({ props }: BlockViewProps<typeof texte>) {
    return (
        <div className={ALIGN_CLASS[props.align]}>
            <Paragraphs text={props.body} />
        </div>
    );
}
