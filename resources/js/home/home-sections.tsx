import { formatMilestoneDate } from '@/home/labels';
import { t } from '@/home/t';
import type { Milestone } from '@/home/timeline';

function Section({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="border-t border-border pt-5 pb-6"
        >
            <h2 id={id} className="mb-3 text-[1.0625rem] font-bold">
                {title}
            </h2>
            {children}
        </section>
    );
}

function Empty({ title, hint }: { title: string; hint: string }) {
    return (
        <>
            <p className="text-[0.9375rem]">{title}</p>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                {hint}
            </p>
        </>
    );
}

/**
 * Les quatre emplacements de la maquette sous la prochaine action (design.md §11.4) : Réponses, À venir, Reste à payer,
 * Depuis votre dernière visite. Aucun module n'existe encore : chacun montre un état vide vrai, sans chiffre, qui dit
 * ce qui viendra s'y poser. « À venir » ne liste que des jalons réels de la frise. Chaque module remplacera l'état vide
 * du sien : réponses (tâche 35), à venir (63, 64), reste à payer (65, seulement avec `budget.view`, S9), nouveautés
 * (21, 35, 64 et une date de dernière visite).
 */
export function HomeSections({ upcoming }: { upcoming: readonly Milestone[] }) {
    return (
        <div className="grid gap-x-10 md:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
            <Section id="home-replies" title={t('home.replies.title')}>
                <Empty
                    title={t('home.replies.empty')}
                    hint={t('home.replies.hint')}
                />
            </Section>
            <Section id="home-upcoming" title={t('home.upcoming.title')}>
                {upcoming.length === 0 ? (
                    <Empty
                        title={t('home.upcoming.empty')}
                        hint={t('home.upcoming.hint')}
                    />
                ) : (
                    <>
                        <ul>
                            {upcoming.map((milestone) => (
                                <li
                                    key={milestone.key}
                                    className="grid grid-cols-[4.5rem_1fr] items-baseline gap-3 border-b border-border py-2.5 last:border-b-0"
                                >
                                    <span className="text-[0.8125rem] font-semibold text-muted-foreground tabular-nums">
                                        {formatMilestoneDate(
                                            milestone.date,
                                            false,
                                        )}
                                    </span>
                                    <span className="text-sm">
                                        {milestone.key === 'lastMonth'
                                            ? t('home.upcoming.lastMonth')
                                            : t('home.upcoming.wedding')}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('home.upcoming.hint')}
                        </p>
                    </>
                )}
            </Section>
            <Section id="home-money" title={t('home.money.title')}>
                <Empty
                    title={t('home.money.empty')}
                    hint={t('home.money.hint')}
                />
            </Section>
            <Section id="home-feed" title={t('home.feed.title')}>
                <Empty
                    title={t('home.feed.empty')}
                    hint={t('home.feed.hint')}
                />
            </Section>
        </div>
    );
}
