import type { infos } from '../definitions/infos.ts';
import { Paragraphs } from './paragraphs.tsx';
import type { BlockViewProps } from './types.ts';

/** Rendu du bloc « Infos » : une rubrique par entrée de la liste. */
export function InfosView({ id, props }: BlockViewProps<typeof infos>) {
    return (
        <section aria-labelledby={`${id}-title`} className="py-6">
            <h2 id={`${id}-title`} className="text-xl font-semibold">
                {props.title}
            </h2>
            {props.items.map((item, index) => (
                <div key={index} className="mt-4">
                    <h3 className="font-medium">{item.label}</h3>
                    <Paragraphs text={item.text} />
                </div>
            ))}
        </section>
    );
}
