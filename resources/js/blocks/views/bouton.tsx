import type { bouton } from '../definitions/bouton.ts';
import { isSafeUrl } from '../safe-url.ts';
import type { BlockViewProps } from './types.ts';

/** Rendu du bloc libre « Bouton » : un lien. Une URL vide ou non sûre (défense en profondeur, S4) n'affiche rien. */
export function BoutonView({ props }: BlockViewProps<typeof bouton>) {
    if (props.url === '' || !isSafeUrl(props.url)) {
        return null;
    }

    return (
        <p>
            <a
                href={props.url}
                rel="noopener noreferrer"
                className={
                    props.variant === 'solid'
                        ? 'inline-block rounded-md bg-primary px-4 py-2 text-primary-foreground'
                        : 'inline-block rounded-md border border-border px-4 py-2 text-foreground'
                }
            >
                {props.label}
            </a>
        </p>
    );
}
