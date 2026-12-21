import { Head, Link, usePage } from '@inertiajs/react';
import { History } from 'lucide-react';
import { useState } from 'react';
import { show } from '@/actions/App/Http/Controllers/EventResponsesController';
import { Badge } from '@/components/ui/badge';
import { buttonVariants } from '@/components/ui/button';
import { HouseholdHistory } from '@/responses/household-history';
import { formatSentAt, rowsFor, type StatusFilter } from '@/responses/format';
import { t } from '@/responses/t';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Responses = App.Domains.Guests.Public.Data.EventResponsesData;
type Row = App.Domains.Guests.Public.Data.EventResponseRowData;
type Health = App.Domains.Guests.Public.Data.PersonHealthData;
type EventResponsesProps = {
    responses: Responses;
    events: { id: string; name: string }[];
    history: App.Domains.Guests.Public.Data.HouseholdResponseLogData | null;
    /** Présente seulement pour `guests.health.view` (S12) : sans ce droit, la clé n'existe pas. */
    health?: Health[];
};

const BADGE = {
    yes: 'success',
    no: 'destructive',
    pending: 'warning',
} as const;

/**
 * Écran « Réponses » d'un événement (tâche 35a) : les compteurs oui / non / sans réponse, la liste des personnes invitées avec
 * leur réponse, et l'historique d'un foyer (`?household=<id>`). Lecture seule, `rsvp.manage` (S9). Les props sont des DTO (S8).
 */
export default function EventResponses() {
    const { responses, events, history, health } =
        usePage<EventResponsesProps>().props;
    const healthOf = new Map((health ?? []).map((h) => [h.personId, h]));
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [filter, setFilter] = useState<StatusFilter>('all');
    const shown = rowsFor(responses.rows, filter);
    const counts = [
        { key: 'yes', value: responses.yes },
        { key: 'no', value: responses.no },
        { key: 'pending', value: responses.pending },
    ] as const;

    return (
        <>
            <Head
                title={t('responses.pageTitle', {
                    event: responses.event.name,
                })}
            />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                <header className="mb-5">
                    <h1 className="text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]">
                        {t('responses.title')}
                    </h1>
                    <nav
                        aria-label={t('responses.events.label')}
                        className="mt-3 flex flex-wrap gap-2"
                    >
                        {events.map((event) => (
                            <Link
                                key={event.id}
                                href={show.url({
                                    wedding: slug,
                                    event: event.id,
                                })}
                                aria-current={
                                    event.id === responses.event.id
                                        ? 'page'
                                        : undefined
                                }
                                className={buttonVariants({
                                    variant:
                                        event.id === responses.event.id
                                            ? 'default'
                                            : 'outline',
                                    size: 'sm',
                                })}
                            >
                                {event.name}
                            </Link>
                        ))}
                    </nav>
                </header>

                <dl
                    aria-label={t('responses.counts.label')}
                    className="mb-5 grid grid-cols-3 gap-2 md:gap-4"
                >
                    {counts.map(({ key, value }) => (
                        <div
                            key={key}
                            className="rounded-md border border-border p-3 md:p-4"
                        >
                            <dt className="text-xs text-muted-foreground md:text-sm">
                                {t(`responses.${key}`)}
                            </dt>
                            <dd className="text-2xl font-bold tabular-nums md:text-3xl">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>

                {responses.rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('responses.empty')}
                    </p>
                ) : (
                    <>
                        <div
                            role="group"
                            aria-label={t('responses.filter.label')}
                            className="mb-3 flex flex-wrap gap-2"
                        >
                            {(['all', 'yes', 'no', 'pending'] as const).map(
                                (key) => (
                                    <button
                                        key={key}
                                        type="button"
                                        aria-pressed={filter === key}
                                        onClick={() => setFilter(key)}
                                        className={buttonVariants({
                                            variant:
                                                filter === key
                                                    ? 'default'
                                                    : 'outline',
                                            size: 'sm',
                                        })}
                                    >
                                        {key === 'all'
                                            ? t('responses.filter.all', {
                                                  count: responses.rows.length,
                                              })
                                            : t(`responses.${key}`)}
                                    </button>
                                ),
                            )}
                        </div>
                        {shown.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('responses.emptyFilter')}
                            </p>
                        ) : (
                            <ul
                                aria-label={t('responses.list.label', {
                                    event: responses.event.name,
                                })}
                            >
                                {shown.map((row) => (
                                    <ResponseRow
                                        key={row.personId}
                                        row={row}
                                        health={healthOf.get(row.personId)}
                                        eventId={responses.event.id}
                                        slug={slug}
                                    />
                                ))}
                            </ul>
                        )}
                    </>
                )}

                {history !== null && (
                    <HouseholdHistory
                        log={history}
                        eventId={responses.event.id}
                    />
                )}
            </div>
        </>
    );
}

function ResponseRow({
    row,
    health,
    eventId,
    slug,
}: {
    row: Row;
    health: Health | undefined;
    eventId: string;
    slug: string;
}) {
    return (
        <li className="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 border-b border-border py-2 first:border-t md:min-h-11">
            <span className="min-w-[8rem] flex-1">
                <span className="block font-medium">{row.name}</span>
                <span className="block text-xs text-muted-foreground">
                    {row.householdName}
                </span>
                {health !== undefined && (
                    <span className="block text-xs">
                        {health.readable
                            ? t('responses.health.allergies', {
                                  value: health.allergies ?? '',
                              })
                            : t('responses.health.unreadable')}
                    </span>
                )}
            </span>
            {row.answeredAt !== null && (
                <span className="text-xs text-muted-foreground tabular-nums">
                    {t('responses.answeredOn', {
                        date: formatSentAt(row.answeredAt),
                    })}
                </span>
            )}
            <Badge variant={BADGE[row.status]}>
                {t(`responses.status.${row.status}`)}
            </Badge>
            <Link
                href={show.url(
                    { wedding: slug, event: eventId },
                    { query: { household: row.householdId } },
                )}
                preserveScroll
                preserveState
                only={['history']}
                aria-label={t('responses.history.open', {
                    household: row.householdName,
                })}
                className={buttonVariants({ variant: 'ghost', size: 'sm' })}
            >
                <History aria-hidden="true" />
            </Link>
        </li>
    );
}
