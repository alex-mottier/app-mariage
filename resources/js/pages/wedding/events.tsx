import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { SUGGESTIONS, formatWallTime, toggleName } from '@/events/event-form';
import { InvitationGrid } from '@/events/invitation-grid';
import { t } from '@/events/t';
import { storeMany } from '@/routes/wedding/events';
import { parsePanel, withPanel } from '@/shell/panel';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type EventData = App.Domains.Core.Public.Data.EventData;
type EventsProps = {
    events: App.Domains.Core.Public.Data.EventListData;
    invitations: App.Domains.Guests.Public.Data.EventInvitationGridData;
};

/**
 * Écran « Événements » (tâche 27a), d'après la maquette Carnet : sans événement, « Quels moments composent votre journée ? »
 * (des puces à choisir, puis un bouton qui les crée d'un coup) ; avec, la liste, une ligne par événement, et « Ajouter un
 * événement ». Le panneau d'un événement s'ouvre depuis une ligne (`?panel=event:<id>`, enregistré dans `shell/panels.ts`).
 */
export default function WeddingEvents() {
    const { events, invitations } = usePage<EventsProps>().props;

    return (
        <>
            <Head title={t('events.pageTitle')} />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                {events.events.length === 0 ? (
                    <EmptyState />
                ) : (
                    <>
                        <EventList events={events.events} />
                        <InvitationGrid grid={invitations} />
                    </>
                )}
            </div>
        </>
    );
}

function EventList({ events }: { events: EventData[] }) {
    const { url } = usePage();
    const open = parsePanel(new URL(url, 'http://shell.invalid').search);

    return (
        <>
            <header className="mb-6 flex flex-wrap items-end justify-between gap-3">
                <h1 className="text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]">
                    {t('events.title')}
                </h1>
                <Link
                    href={withPanel(url, { type: 'event', id: null })}
                    preserveScroll
                    preserveState
                    className={buttonVariants()}
                >
                    <Plus aria-hidden="true" />
                    {t('events.add')}
                </Link>
            </header>
            <ul aria-label={t('events.list.label')}>
                {events.map((event) => (
                    <li
                        key={event.id}
                        className="border-b border-border first:border-t"
                    >
                        <Link
                            href={withPanel(url, {
                                type: 'event',
                                id: event.id,
                            })}
                            preserveScroll
                            preserveState
                            aria-label={t('events.row.open', {
                                name: event.name,
                            })}
                            aria-current={
                                open?.type === 'event' && open.id === event.id
                                    ? 'true'
                                    : undefined
                            }
                            className="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 py-2 hover:bg-accent/50 aria-[current]:bg-accent md:min-h-11"
                        >
                            <span className="flex-1 font-medium">
                                {event.name}
                            </span>
                            {!event.rsvpEnabled && (
                                <Badge variant="outline">
                                    {t('events.row.repliesClosed')}
                                </Badge>
                            )}
                            <span className="text-[0.8125rem] text-muted-foreground tabular-nums">
                                {detailOf(event)}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </>
    );
}

/** « sam. 12 juin 2027 à 15:00 · Église Saint-Martin », ou « Heure et lieu à préciser » (maquette). */
function detailOf(event: EventData): string {
    const parts = [
        event.startsAt === null ? null : formatWallTime(event.startsAt),
        event.venue,
    ].filter((part): part is string => part !== null && part !== '');

    return parts.length === 0 ? t('events.row.toSpecify') : parts.join(' · ');
}

function EmptyState() {
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [selected, setSelected] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);
    const count = selected.length;

    const create = () =>
        router.post(
            storeMany.url(slug),
            { names: selected },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );

    return (
        <>
            <h1 className="sr-only">{t('events.title')}</h1>
            <section className="max-w-xl py-8">
                <h2 className="mb-2 text-[1.375rem] font-bold">
                    {t('events.empty.title')}
                </h2>
                <p className="mb-5 max-w-[60ch] text-[0.9375rem] leading-relaxed text-muted-foreground">
                    {t('events.empty.text')}
                </p>
                <div
                    role="group"
                    aria-label={t('events.empty.chips')}
                    className="mb-5 flex flex-wrap gap-2"
                >
                    {SUGGESTIONS.map((key) => {
                        const name = t(key);
                        const pressed = selected.includes(name);

                        return (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={pressed}
                                onClick={() =>
                                    setSelected((current) =>
                                        toggleName(current, name),
                                    )
                                }
                                className="inline-flex h-8 items-center gap-1.5 rounded-md border border-border px-2.5 text-[0.8125rem] font-medium transition-colors duration-[120ms] hover:border-input focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none aria-pressed:border-transparent aria-pressed:bg-accent aria-pressed:text-accent-foreground"
                            >
                                {pressed ? (
                                    <Check
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Plus
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                )}
                                {name}
                            </button>
                        );
                    })}
                </div>
                <Button
                    type="button"
                    disabled={count === 0 || processing}
                    onClick={create}
                >
                    {count === 0
                        ? t('events.empty.none')
                        : count === 1
                          ? t('events.empty.createOne')
                          : t('events.empty.createMany', { count })}
                </Button>
            </section>
        </>
    );
}
