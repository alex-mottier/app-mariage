import type { titre } from '../definitions/titre.ts';
import { ALIGN_CLASS } from './align.ts';
import type { BlockViewProps } from './types.ts';

/** Rendu du bloc libre « Titre ». */
export function TitreView({ props }: BlockViewProps<typeof titre>) {
    const Tag = props.level;

    return (
        <Tag className={`text-2xl font-semibold ${ALIGN_CLASS[props.align]}`}>
            {props.text}
        </Tag>
    );
}
