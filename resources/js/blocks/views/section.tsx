import type { ReactNode } from 'react';
import {
    columnCount,
    type LayoutProps,
    type Layout,
} from '../layout-tokens.ts';

/*
 * Cadre d'une section ou d'une sous-section : le MÊME composant sert le site du mariage et l'aperçu de l'éditeur. Chaque
 * jeton de `layout-tokens.ts` est associé ici à une classe de l'échelle du thème (jamais de valeur libre, jamais de `style`).
 */

const GRID: Readonly<Record<Layout, string>> = {
    '1': 'grid-cols-1',
    '1-1': 'md:grid-cols-2',
    '1-2': 'md:grid-cols-[1fr_2fr]',
    '2-1': 'md:grid-cols-[2fr_1fr]',
    '1-1-1': 'md:grid-cols-3',
    '1-1-1-1': 'md:grid-cols-2 lg:grid-cols-4',
};

const GAP: Readonly<Record<LayoutProps['gap'], string>> = {
    none: 'gap-0',
    sm: 'gap-4',
    md: 'gap-8',
    lg: 'gap-12',
};

const SPACE_BEFORE: Readonly<Record<LayoutProps['spaceBefore'], string>> = {
    none: 'pt-0',
    sm: 'pt-4',
    md: 'pt-8',
    lg: 'pt-16',
    xl: 'pt-24',
};

const SPACE_AFTER: Readonly<Record<LayoutProps['spaceAfter'], string>> = {
    none: 'pb-0',
    sm: 'pb-4',
    md: 'pb-8',
    lg: 'pb-16',
    xl: 'pb-24',
};

const BACKGROUND: Readonly<Record<LayoutProps['background'], string>> = {
    none: '',
    surface: 'bg-card text-card-foreground',
    muted: 'bg-muted text-foreground',
    primary: 'bg-primary text-primary-foreground',
    accent: 'bg-accent text-accent-foreground',
    // L'image vient de la médiathèque (tâche 40) ; d'ici là, fond du thème.
    image: 'bg-muted text-foreground',
};

const WIDTH: Readonly<Record<LayoutProps['width'], string>> = {
    centered: 'mx-auto max-w-5xl px-4',
    full: 'w-full px-4',
};

export function SectionFrame({
    props,
    columns,
    nested = false,
}: {
    props: LayoutProps;
    /** Une entrée par colonne ; seules les `columnCount(layout)` premières sont affichées. */
    columns: readonly ReactNode[];
    nested?: boolean;
}) {
    const used = columns.slice(0, columnCount(props.layout));
    const Tag = nested ? 'div' : 'section';
    const grid = [
        props.mobileOrder === 'reverse'
            ? 'flex flex-col-reverse md:grid'
            : 'grid',
        GRID[props.layout],
        GAP[props.gap],
    ].join(' ');

    return (
        <Tag
            data-layout={props.layout}
            data-background-media={props.backgroundMedia}
            className={[
                BACKGROUND[props.background],
                SPACE_BEFORE[props.spaceBefore],
                SPACE_AFTER[props.spaceAfter],
            ]
                .filter(Boolean)
                .join(' ')}
        >
            <div className={WIDTH[props.width]}>
                <div className={grid}>
                    {used.map((column, index) => (
                        <div key={index} className="min-w-0">
                            {column}
                        </div>
                    ))}
                </div>
            </div>
        </Tag>
    );
}
