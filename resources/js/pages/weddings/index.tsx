import { Head, Link, usePage } from '@inertiajs/react';
import { Pin, Search } from 'lucide-react';
import { useState } from 'react';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { home } from '@/routes/wedding';
import { togglePin } from '@/shell/pin-wedding';
import { countdownLabel } from '@/shell/wedding-labels';
import { WeddingMonogram } from '@/shell/wedding-monogram';
import {
    daysUntil,
    filterWeddings,
    formatWeddingDate,
    isCelebrated,
    weddingNames,
    type ShellWedding,
} from '@/shell/weddings';

type Filter = 'all' | 'watch' | 'soon' | 'celebrated';

/** « Dans les 6 mois » : de aujourd'hui à 183 jours (design.md §11, maquette B). */
const SOON_DAYS = 183;

const filters: readonly Filter[] = ['all', 'watch', 'soon', 'celebrated'];

function matchesFilter(wedding: ShellWedding, filter: Filter, today: Date) {
    // « À surveiller » : retards et nouvelles réponses. Aucun module n'émet encore ce signal : le filtre est montré à 0
    // (la structure de la maquette) et inactif, puis chaque module le branchera ici.
    if (filter === 'watch') {
        return false;
    }

    if (filter === 'celebrated') {
        return isCelebrated(wedding, today);
    }

    if (filter === 'soon') {
        const days = daysUntil(wedding.date, today);

        return days !== null && days >= 0 && days <= SOON_DAYS;
    }

    return true;
}

/**
 * Lanceur « Mes mariages » (concept B, design.md §11.2) : une carte par mariage du compte, les épinglés d'abord (dans
 * l'ordre où le compte les a épinglés, bouton sur chaque carte), puis du plus proche au plus lointain, avec filtres et
 * recherche. La liste vient de `ListUserWeddings` (prop partagée) : jamais un mariage sans appartenance.
 * Les indicateurs de retard et de nouvelles réponses arrivent avec leurs modules ; aucun faux chiffre en attendant.
 */
export default function WeddingsIndex() {
    const { weddings } = usePage<{ weddings: ShellWedding[] }>().props;
    const [today] = useState(() => new Date());
    const [filter, setFilter] = useState<Filter>('all');
    const [query, setQuery] = useState('');
    const list = filterWeddings(weddings, query)
        .filter((wedding) => matchesFilter(wedding, filter, today))
        .sort(
            (a, b) =>
                (a.pinRank ?? Infinity) - (b.pinRank ?? Infinity) ||
                Number(isCelebrated(a, today)) - Number(isCelebrated(b, today)),
        );
    const count = (candidate: Filter) =>
        weddings.filter((wedding) => matchesFilter(wedding, candidate, today))
            .length;

    return (
        <>
            <Head title={t('shell.launcher.title')} />
            <div className="mx-auto flex max-w-[1180px] flex-col gap-6 p-4 md:p-8">
                <div className="flex flex-col gap-1">
                    <h1 className="font-display text-3xl font-bold tracking-tight max-md:sr-only">
                        {t('shell.launcher.title')}
                    </h1>
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {t(
                            weddings.length === 1
                                ? 'shell.launcher.countOne'
                                : 'shell.launcher.countMany',
                            { count: weddings.length },
                        )}
                    </p>
                </div>
                {weddings.length === 0 ? (
                    <div className="flex flex-col gap-1 rounded-lg border border-border bg-card p-6">
                        <h2 className="font-display text-lg font-semibold">
                            {t('shell.launcher.noneTitle')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('shell.launcher.noneText')}
                        </p>
                    </div>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-3">
                            <div
                                role="group"
                                aria-label={t('shell.launcher.filters')}
                                className="flex flex-wrap gap-2"
                            >
                                {filters.map((candidate) => (
                                    <button
                                        key={candidate}
                                        type="button"
                                        aria-pressed={filter === candidate}
                                        disabled={candidate === 'watch'}
                                        onClick={() => setFilter(candidate)}
                                        className={cn(
                                            'disabled:cursor-not-allowed disabled:opacity-60',
                                            'inline-flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm font-medium transition-colors duration-[120ms] focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none md:min-h-9',
                                            filter === candidate
                                                ? 'border-transparent bg-accent text-accent-foreground'
                                                : 'border-input hover:bg-accent/60',
                                        )}
                                    >
                                        {t(
                                            `shell.launcher.filter.${candidate}`,
                                        )}
                                        <span className="font-semibold tabular-nums">
                                            {count(candidate)}
                                        </span>
                                    </button>
                                ))}
                            </div>
                            <label className="relative ml-auto flex w-full items-center sm:w-64">
                                <Search
                                    className="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span className="sr-only">
                                    {t('shell.launcher.search')}
                                </span>
                                <input
                                    type="search"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder={t(
                                        'shell.launcher.searchPlaceholder',
                                    )}
                                    className="h-11 w-full rounded-md border border-input bg-background pr-3 pl-9 text-sm outline-none placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background md:h-9"
                                />
                            </label>
                        </div>
                        {list.length === 0 ? (
                            <div className="flex flex-col gap-1 rounded-lg border border-border bg-card p-6">
                                <h2 className="font-display text-lg font-semibold">
                                    {t('shell.launcher.emptyTitle')}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t('shell.launcher.emptyText')}
                                </p>
                            </div>
                        ) : (
                            <div className="@container">
                                <ul className="grid gap-4 @xl:grid-cols-2 @[68rem]:grid-cols-3">
                                    {list.map((wedding) => (
                                        <li
                                            key={wedding.slug}
                                            className={cn(
                                                'relative flex flex-col gap-3 rounded-lg border border-border bg-card p-4 transition-colors duration-[120ms] focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 focus-within:ring-offset-background hover:bg-accent/40',
                                                isCelebrated(wedding, today) &&
                                                    'opacity-80',
                                            )}
                                        >
                                            <div className="flex items-start gap-3">
                                                <WeddingMonogram
                                                    wedding={wedding}
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <h2 className="truncate font-display text-lg leading-tight font-bold tracking-tight">
                                                        <Link
                                                            href={home(
                                                                wedding.slug,
                                                            )}
                                                            prefetch
                                                            className="outline-none after:absolute after:inset-0"
                                                        >
                                                            {weddingNames(
                                                                wedding,
                                                            )}
                                                        </Link>
                                                    </h2>
                                                    <p className="text-sm text-muted-foreground tabular-nums">
                                                        {[
                                                            formatWeddingDate(
                                                                wedding.date,
                                                            ) ??
                                                                t(
                                                                    'shell.wedding.dateToBeSet',
                                                                ),
                                                            wedding.venue,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(', ')}
                                                    </p>
                                                </div>
                                                <button
                                                    type="button"
                                                    aria-pressed={
                                                        wedding.pinRank !== null
                                                    }
                                                    aria-label={t(
                                                        wedding.pinRank === null
                                                            ? 'shell.launcher.pin'
                                                            : 'shell.launcher.unpin',
                                                        {
                                                            names: weddingNames(
                                                                wedding,
                                                            ),
                                                        },
                                                    )}
                                                    onClick={() =>
                                                        togglePin(wedding)
                                                    }
                                                    className="relative z-10 -mt-1 -mr-1 flex size-11 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors duration-[120ms] hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none md:size-9"
                                                >
                                                    <Pin
                                                        className={cn(
                                                            'size-4',
                                                            wedding.pinRank !==
                                                                null &&
                                                                'fill-current text-primary',
                                                        )}
                                                        aria-hidden="true"
                                                    />
                                                </button>
                                            </div>
                                            <div className="flex items-center gap-3 text-sm">
                                                <span className="text-muted-foreground">
                                                    {t(
                                                        'shell.launcher.answers',
                                                    )}
                                                </span>
                                                <span
                                                    aria-hidden="true"
                                                    className="h-1.5 min-w-8 flex-1 rounded-full bg-muted"
                                                />
                                                <span className="text-muted-foreground">
                                                    {t(
                                                        'shell.launcher.noGuests',
                                                    )}
                                                </span>
                                            </div>
                                            <div className="mt-auto flex items-end justify-between gap-3">
                                                <p className="text-sm text-muted-foreground">
                                                    {t(
                                                        isCelebrated(
                                                            wedding,
                                                            today,
                                                        )
                                                            ? 'shell.launcher.celebrated'
                                                            : 'shell.launcher.invitesNotSent',
                                                    )}
                                                </p>
                                                <p className="font-display text-lg font-bold tabular-nums">
                                                    {countdownLabel(
                                                        wedding,
                                                        today,
                                                    )}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
