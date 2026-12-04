import type { repondre } from '../definitions/repondre.ts';
import type { BlockViewProps } from './types.ts';

/** Chemin de la réponse (RSVP) sur le site du mariage ; la page arrive avec la tâche 32. */
export const RSVP_PATH = '/rsvp';

/** Rendu du bloc « Répondre » : une invitation à répondre, avec un lien vers la page de réponse. */
export function RepondreView({ id, props }: BlockViewProps<typeof repondre>) {
    return (
        <section aria-labelledby={`${id}-title`} className="py-6 text-center">
            <h2 id={`${id}-title`} className="text-xl font-semibold">
                {props.title}
            </h2>
            {props.intro === '' ? null : (
                <p className="mt-2 text-muted-foreground">{props.intro}</p>
            )}
            <p className="mt-4">
                <a
                    href={RSVP_PATH}
                    className="inline-block rounded-md bg-primary px-4 py-2 text-primary-foreground"
                >
                    {props.buttonLabel}
                </a>
            </p>
        </section>
    );
}
