import type { histoire } from '../definitions/histoire.ts';
import { Paragraphs } from './paragraphs.tsx';
import type { BlockViewProps } from './types.ts';

/** Rendu du bloc « Histoire » : le récit, un paragraphe par ligne vide. */
export function HistoireView({ id, props }: BlockViewProps<typeof histoire>) {
    return (
        <section aria-labelledby={`${id}-title`} className="py-6">
            <h2 id={`${id}-title`} className="text-xl font-semibold">
                {props.title}
            </h2>
            <Paragraphs text={props.body} />
        </section>
    );
}
