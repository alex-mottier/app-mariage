import type { programme } from '../definitions/programme.ts';
import { isSafeUrl } from '../safe-url.ts';
import type { BlockViewProps } from './types.ts';
import { t } from '@/guest/i18n';

/** Rendu du bloc « Programme » : pur (props et données, aucun effet), donc identique côté serveur (SSR) et navigateur. */
export function ProgrammeView({
    id,
    props,
    data,
}: BlockViewProps<typeof programme>) {
    const day = new Intl.DateTimeFormat('fr-CH', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: data.timezone,
    });
    const hour = new Intl.DateTimeFormat('fr-CH', {
        hour: '2-digit',
        minute: '2-digit',
        timeZone: data.timezone,
    });

    return (
        <section aria-labelledby={`${id}-title`} className="py-6">
            <h2 id={`${id}-title`} className="text-xl font-semibold">
                {props.title}
            </h2>
            {props.intro === '' ? null : (
                <p className="mt-2 text-muted-foreground">{props.intro}</p>
            )}
            {data.events.length === 0 ? (
                <p className="mt-4 text-sm text-muted-foreground">
                    {t('guest.programme.empty')}
                </p>
            ) : (
                <ol className="mt-4 space-y-4">
                    {data.events.map((event) => (
                        <li key={event.id} data-event={event.id}>
                            <p className="font-medium">{event.name}</p>
                            <p className="text-sm">
                                <time dateTime={event.startsAt}>
                                    {t('guest.programme.when', {
                                        day: day.format(
                                            new Date(event.startsAt),
                                        ),
                                        hour: hour.format(
                                            new Date(event.startsAt),
                                        ),
                                    })}
                                </time>
                            </p>
                            {props.showVenues ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('guest.programme.venue', {
                                        name: event.venueName,
                                        address: event.venueAddress,
                                    })}
                                </p>
                            ) : null}
                        </li>
                    ))}
                </ol>
            )}
            {props.mapUrl !== '' && isSafeUrl(props.mapUrl) ? (
                <p className="mt-4">
                    <a
                        href={props.mapUrl}
                        rel="noopener noreferrer"
                        className="underline"
                    >
                        {t('guest.programme.map')}
                    </a>
                </p>
            ) : null}
        </section>
    );
}
