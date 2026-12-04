import { Link } from '@inertiajs/react';
import { ChevronDown, Info } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { actionHref } from '@/home/next-action-targets';
import {
    deferAction,
    pickNextAction,
    readDeferred,
    resetDeferred,
} from '@/home/next-action';
import { t } from '@/home/t';
import { cn } from '@/lib/utils';

type ActionKey = App.Domains.Home.Public.Data.NextActionKey;

/** `localStorage` peut lever (mode privé) : « Plus tard » ne vaut alors que pour la page ouverte. */
function browserStorage(): Storage | null {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

const copy = {
    partnerNames: {
        title: 'home.action.partnerNames.title',
        text: 'home.action.partnerNames.text',
        why: 'home.action.partnerNames.why',
    },
    weddingDate: {
        title: 'home.action.weddingDate.title',
        text: 'home.action.weddingDate.text',
        why: 'home.action.weddingDate.why',
    },
    inviteCoOrganizer: {
        title: 'home.action.inviteCoOrganizer.title',
        text: 'home.action.inviteCoOrganizer.text',
        why: 'home.action.inviteCoOrganizer.why',
    },
} as const satisfies Record<
    ActionKey,
    Record<'title' | 'text' | 'why', string>
>;

const cardClasses =
    'grid gap-x-6 gap-y-1 rounded-lg bg-accent p-5 text-foreground sm:grid-cols-[1fr_auto] sm:items-center sm:px-[1.375rem] animate-[rise_var(--d-in)_var(--ease-out)_both]';

/**
 * « Prochaine action » (design.md §11.4) : une seule carte, avec son « pourquoi maintenant » ; « Plus tard » la
 * reporte à demain et montre la suivante (« 2 sur 3 »). Quand tout est reporté ou fait, un message calme. Les actions
 * viennent du serveur ; ici on ne fait que choisir et mémoriser le report (par mariage, jusqu'à minuit).
 */
export function NextActionSection({
    actions,
    slug,
    today,
    calmText,
}: {
    actions: readonly ActionKey[];
    slug: string;
    today: Date;
    /** Phrase de la carte « rien d'urgent » (prochain jalon réel). */
    calmText: string;
}) {
    const [deferred, setDeferred] = useState(() =>
        readDeferred(browserStorage(), slug, today),
    );
    const [announcement, setAnnouncement] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    const choice = pickNextAction(actions, deferred);

    const later = (key: ActionKey) => {
        deferAction(browserStorage(), slug, key, today);

        const next = [...deferred, key];
        const after = pickNextAction(actions, next);

        setDeferred(next);
        setAnnouncement(
            after.kind === 'action'
                ? t('home.next.laterDone', { title: t(copy[after.key].title) })
                : t('home.next.laterDoneLast'),
        );
        heading.current?.focus();
    };

    const showAgain = () => {
        resetDeferred(browserStorage(), slug);
        setDeferred([]);
        setAnnouncement('');
        heading.current?.focus();
    };

    const href = choice.kind === 'action' ? actionHref(choice.key, slug) : null;

    return (
        <section
            aria-labelledby="home-next"
            className="my-5 flex flex-col gap-3"
        >
            <div className="flex items-baseline gap-3">
                <h2
                    id="home-next"
                    ref={heading}
                    tabIndex={-1}
                    className="text-[1.0625rem] font-bold outline-none focus-visible:underline"
                >
                    {t('home.next.title')}
                </h2>
                {choice.kind === 'action' && choice.total > 1 && (
                    <span className="ml-auto text-[0.8125rem] text-muted-foreground tabular-nums">
                        {t('home.next.rank', {
                            rank: choice.rank,
                            total: choice.total,
                        })}
                    </span>
                )}
            </div>
            <p role="status" className="sr-only">
                {announcement}
            </p>
            {choice.kind === 'action' && (
                <div
                    className={cardClasses}
                    data-test="next-action"
                    key={choice.key}
                >
                    <h3 className="text-xl font-bold">
                        {t(copy[choice.key].title)}
                    </h3>
                    <p className="text-sm sm:col-start-1">
                        {t(copy[choice.key].text)}
                    </p>
                    <p className="flex items-start gap-1.5 text-sm sm:col-start-1">
                        <Info
                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span>
                            {t('home.next.why', {
                                why: t(copy[choice.key].why, { slug }),
                            })}
                        </span>
                    </p>
                    {href === null && (
                        <p className="text-sm text-muted-foreground sm:col-start-1">
                            {t('home.next.soon')}
                        </p>
                    )}
                    <div className="mt-3 flex flex-wrap items-center gap-2 sm:col-start-2 sm:row-span-3 sm:row-start-1 sm:mt-0 sm:justify-end">
                        {href !== null && (
                            <Button asChild>
                                <Link href={href}>
                                    {t(copy[choice.key].title)}
                                </Link>
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="ghost"
                            className={cn(href === null && 'max-sm:-ml-4')}
                            onClick={() => later(choice.key)}
                        >
                            {t('home.next.later')}
                            <ChevronDown aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            )}
            {choice.kind === 'deferred' && (
                <div className={cardClasses} data-test="next-action-deferred">
                    <h3 className="text-xl font-bold">
                        {t('home.next.deferredTitle')}
                    </h3>
                    <p className="text-sm sm:col-start-1">
                        {t(
                            choice.total === 1
                                ? 'home.next.deferredTextOne'
                                : 'home.next.deferredText',
                            { count: choice.total },
                        )}
                    </p>
                    <div className="mt-3 sm:col-start-2 sm:row-span-2 sm:row-start-1 sm:mt-0">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={showAgain}
                        >
                            {t('home.next.deferredShow')}
                        </Button>
                    </div>
                </div>
            )}
            {choice.kind === 'calm' && (
                <div className={cardClasses} data-test="next-action-calm">
                    <h3 className="text-xl font-bold">
                        {t('home.next.calmTitle')}
                    </h3>
                    <p className="text-sm">{calmText}</p>
                </div>
            )}
        </section>
    );
}
