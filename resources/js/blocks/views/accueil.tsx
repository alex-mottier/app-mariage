import type { accueil } from '../definitions/accueil.ts';
import type { BlockViewProps } from './types.ts';

/** Rendu du bloc « Accueil » : l'en-tête du site. Pur, identique côté serveur (SSR) et navigateur. */
export function AccueilView({ id, props }: BlockViewProps<typeof accueil>) {
    return (
        <section aria-labelledby={`${id}-title`} className="py-8 text-center">
            <h1 id={`${id}-title`} className="text-3xl font-semibold">
                {props.title}
            </h1>
            {props.subtitle === '' ? null : (
                <p className="mt-2 text-muted-foreground">{props.subtitle}</p>
            )}
        </section>
    );
}
