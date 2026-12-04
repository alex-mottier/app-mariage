import { Head, usePage } from '@inertiajs/react';
import { CalendarDays, MapPin } from 'lucide-react';
import { useState } from 'react';
import { Frise } from '@/home/frise';
import { HomeSections } from '@/home/home-sections';
import {
    firstName,
    formatMilestoneDate,
    formatToday,
    titleParts,
} from '@/home/labels';
import { NextActionSection } from '@/home/next-action-section';
import { buildTimeline, nextMilestone } from '@/home/timeline';
import { t } from '@/home/t';
import { formatWeddingDate, daysUntil } from '@/shell/weddings';
import { currentWeddingSlug } from '@/shell/wedding-switcher';
import type { Auth } from '@/types';

type HomeProps = {
    home: App.Domains.Home.Public.Data.WeddingHomeData;
    auth: Auth;
};

/**
 * Accueil d'un mariage (tâche 18f, design.md §11.4) : une phrase, la frise jusqu'au jour J, une seule prochaine action,
 * puis les quatre emplacements de la maquette. Tout vient de ce qui existe ; les blocs dont le module manque montrent
 * un état vide vrai, jamais de faux chiffre (voir `HomeSections` et taches-J1/J2).
 */
export default function WeddingHome() {
    const { home, auth } = usePage<HomeProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [today] = useState(() => new Date());
    const days = daysUntil(home.date, today);
    const title = titleParts(days);
    const timeline = buildTimeline(home.createdOn, home.date, today);
    const milestone = nextMilestone(timeline);
    const name = firstName(auth.user?.name);
    const date = formatToday(today);
    const weddingDate = formatWeddingDate(home.date);
    const calmText =
        days !== null && days < 0
            ? t('home.next.calmTextCelebrated')
            : milestone === null
              ? t('home.next.calmTextNoDate')
              : t(
                    milestone.key === 'lastMonth'
                        ? 'home.next.calmTextLastMonth'
                        : 'home.next.calmTextWedding',
                    { date: formatMilestoneDate(milestone.date, false) },
                );

    return (
        <>
            <Head title={t('home.pageTitle')} />
            <div className="mx-auto flex max-w-[65rem] flex-col p-4 md:p-8">
                <section aria-labelledby="home-title" className="pb-6">
                    <p className="mb-1.5 text-sm text-muted-foreground">
                        {name === null
                            ? t('home.greetingAnonymous', { date })
                            : t('home.greeting', { name, date })}
                    </p>
                    <h1
                        id="home-title"
                        className="text-3xl leading-[1.05] font-bold tracking-[-0.035em] md:text-[2.5rem]"
                    >
                        {title.before}
                        {title.highlight !== null && (
                            <span className="text-primary tabular-nums">
                                {title.highlight}
                            </span>
                        )}
                        {title.after}
                    </h1>
                    {(weddingDate !== null || home.venue !== null) && (
                        <p className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                            {weddingDate !== null && (
                                <span className="flex items-center gap-1.5">
                                    <CalendarDays
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {weddingDate}
                                </span>
                            )}
                            {home.venue !== null && (
                                <span className="flex items-center gap-1.5">
                                    <MapPin
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {home.venue}
                                </span>
                            )}
                        </p>
                    )}
                    {timeline !== null && <Frise timeline={timeline} />}
                    {home.date === null && (
                        <p className="mt-3 text-sm text-muted-foreground">
                            {t('home.noDateHint')}
                        </p>
                    )}
                </section>
                <NextActionSection
                    key={slug}
                    // Une fois le jour J arrivé, les étapes de préparation n'ont plus de raison d'être « maintenant ».
                    actions={days !== null && days <= 0 ? [] : home.nextActions}
                    slug={slug}
                    today={today}
                    calmText={calmText}
                />
                <HomeSections
                    upcoming={
                        timeline?.milestones.filter(
                            (m) =>
                                m.state !== 'past' &&
                                (m.key === 'lastMonth' || m.key === 'wedding'),
                        ) ?? []
                    }
                />
            </div>
        </>
    );
}
