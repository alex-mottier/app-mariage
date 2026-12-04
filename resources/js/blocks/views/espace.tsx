import type { espace } from '../definitions/espace.ts';
import type { BlockViewProps } from './types.ts';

const SIZE: Readonly<Record<'sm' | 'md' | 'lg' | 'xl', string>> = {
    sm: 'h-4',
    md: 'h-8',
    lg: 'h-16',
    xl: 'h-24',
};

/** Rendu du bloc libre « Espace » : un vide vertical décoratif. */
export function EspaceView({ props }: BlockViewProps<typeof espace>) {
    return <div aria-hidden="true" className={SIZE[props.size]} />;
}
