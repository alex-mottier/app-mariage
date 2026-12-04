import { Head, usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { Frise } from '@/home/frise';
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
 * Accueil d'un mariage (tâche 18f, design.md §11.4) : une phrase (« Plus que 191 jours. »), la frise jusqu'au jour J,
 * une seule prochaine action. Tout vient de ce qui existe (prénoms, date, création, appartenances) ; les blocs dont le
 * module manque (réponses par invité, reste à payer, à venir, « Depuis votre dernière visite ») sont absents, jamais
 * remplacés par de faux chiffres : chaque module branchera le sien (voir taches-J1/J2).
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
                    {weddingDate !== null && (
                        <p className="mt-2 flex items-center gap-1.5 text-sm text-muted-foreground">
                            <CalendarDays
                                className="size-4"
                                aria-hidden="true"
                            />
                            <span>{weddingDate}</span>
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
                    actions={home.nextActions}
                    slug={slug}
                    today={today}
                    calmText={calmText}
                />
            </div>
        </>
    );
}
