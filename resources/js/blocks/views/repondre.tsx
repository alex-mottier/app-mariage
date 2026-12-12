import type { repondre } from '../definitions/repondre.ts';
import type { BlockViewProps } from './types.ts';
import { t } from '@/guest/i18n';

/** Chemin de la réponse (RSVP) sur le site du mariage ; la page arrive avec la tâche 32. */
export const RSVP_PATH = '/rsvp';

/** Rendu du bloc « Répondre » : une invitation à répondre, avec un lien vers la page de réponse. */
export function RepondreView({
    id,
    props,
    data,
}: BlockViewProps<typeof repondre>) {
    // La date limite est un jour (`Y-m-d`) sans heure : on la lit à midi UTC pour qu'aucun fuseau ne la décale.
    const deadline =
        data.deadline === null
            ? null
            : new Intl.DateTimeFormat('fr-CH', {
                  day: 'numeric',
                  month: 'long',
                  year: 'numeric',
                  timeZone: 'UTC',
              }).format(new Date(`${data.deadline}T12:00:00Z`));

    return (
        <section aria-labelledby={`${id}-title`} className="py-6 text-center">
            <h2 id={`${id}-title`} className="text-xl font-semibold">
                {props.title}
            </h2>
            {props.intro === '' ? null : (
                <p className="mt-2 text-muted-foreground">{props.intro}</p>
            )}
            {deadline === null ? null : (
                <p className="mt-2 text-sm">
                    {t('guest.repondre.deadline', { day: deadline })}
                </p>
            )}
            {data.open ? (
                <p className="mt-4">
                    <a
                        href={RSVP_PATH}
                        className="inline-block rounded-md bg-primary px-4 py-2 text-primary-foreground"
                    >
                        {props.buttonLabel}
                    </a>
                </p>
            ) : (
                <p className="mt-4 text-sm text-muted-foreground">
                    {t('guest.repondre.closed')}
                </p>
            )}
        </section>
    );
}
