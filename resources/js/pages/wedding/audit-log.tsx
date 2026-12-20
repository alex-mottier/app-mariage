import { Head, Link, usePage } from '@inertiajs/react';
import { refusalOf, sentenceOf } from '@/audit-log/sentence';
import { t } from '@/audit-log/t';
import { Button } from '@/components/ui/button';

type Entry = App.Domains.Compliance.Public.Data.AuditLogEntryData;
type AuditLogProps = {
    entries: Entry[];
    previousCursor: string | null;
    nextCursor: string | null;
    page: number;
    pageCount: number;
};

const formatter = new Intl.DateTimeFormat('fr-CH', {
    dateStyle: 'long',
    timeStyle: 'short',
});

/**
 * Écran « Journal des actions » (tâche 55d, S8, S12) : lecture seule, réservée aux mariés (le serveur refuse tout autre
 * compte). Chaque ligne est une phrase dont les noms sont résolus côté serveur ; aucun identifiant ni donnée de santé.
 * Une page de 50 lignes à la fois (55c3) : « Précédent » / « Suivant » (désactivés aux bords) suivent le curseur du serveur,
 * qui est dans l'URL (rechargement et retour arrière gardés) ; aucun événement ne sort de l'écran des mariés.
 */
export default function WeddingAuditLog() {
    const { props, url } = usePage<AuditLogProps>();
    const { entries, previousCursor, nextCursor, page, pageCount } = props;

    const path = url.split('?')[0];

    const step = (cursor: string | null, label: string) =>
        cursor === null ? (
            <Button type="button" variant="outline" disabled>
                {label}
            </Button>
        ) : (
            <Button asChild variant="outline">
                <Link href={`${path}?cursor=${encodeURIComponent(cursor)}`}>
                    {label}
                </Link>
            </Button>
        );

    return (
        <>
            <Head title={t('audit.pageTitle')} />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                <header className="mb-6">
                    <h1 className="text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]">
                        {t('audit.title')}
                    </h1>
                    <p className="mt-2 max-w-[60ch] text-[0.9375rem] leading-relaxed text-muted-foreground">
                        {t('audit.intro')}
                    </p>
                </header>
                {entries.length === 0 ? (
                    <p className="text-muted-foreground">{t('audit.empty')}</p>
                ) : (
                    <ul aria-label={t('audit.list.label')}>
                        {entries.map((entry) => {
                            const refusal = refusalOf(entry);

                            return (
                                <li
                                    key={entry.id}
                                    className="flex flex-col gap-1 border-b border-border py-3 first:border-t sm:flex-row sm:items-baseline sm:gap-6"
                                >
                                    <time
                                        dateTime={entry.createdAt}
                                        className="shrink-0 text-[0.8125rem] text-muted-foreground sm:w-56"
                                    >
                                        {formatter.format(
                                            new Date(entry.createdAt),
                                        )}
                                    </time>
                                    <div className="min-w-0">
                                        <p>{sentenceOf(entry)}</p>
                                        {refusal !== null && (
                                            <p className="text-[0.8125rem] text-muted-foreground">
                                                {refusal}
                                            </p>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
                {pageCount > 1 && (
                    <nav
                        aria-label={t('audit.pagination.label')}
                        className="mt-6 flex items-center justify-between gap-3"
                    >
                        {step(previousCursor, t('audit.previous'))}
                        <p className="text-[0.875rem] text-muted-foreground">
                            {t('audit.page', { page, count: pageCount })}
                        </p>
                        {step(nextCursor, t('audit.next'))}
                    </nav>
                )}
            </div>
        </>
    );
}
