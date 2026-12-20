import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { refusalOf, sentenceOf } from '@/audit-log/sentence';
import { t } from '@/audit-log/t';
import { Button } from '@/components/ui/button';

type Entry = App.Domains.Compliance.Public.Data.AuditLogEntryData;
type AuditLogProps = { entries: Entry[]; nextCursor: string | null };

const formatter = new Intl.DateTimeFormat('fr-CH', {
    dateStyle: 'long',
    timeStyle: 'short',
});

/**
 * Écran « Journal des actions » (tâche 55d, S8, S12) : lecture seule, réservée aux mariés (le serveur refuse tout autre
 * compte). Chaque ligne est une phrase dont les noms sont résolus côté serveur ; aucun identifiant ni donnée de santé.
 * « Voir plus » (55c3) charge la page suivante par le curseur du serveur et l'ajoute à la liste (props fusionnées) : aucun
 * événement ne sort de l'écran, et le bouton disparaît en fin de liste.
 */
export default function WeddingAuditLog() {
    const { entries, nextCursor } = usePage<AuditLogProps>().props;
    const [loading, setLoading] = useState(false);

    const loadMore = () => {
        if (nextCursor === null || loading) {
            return;
        }

        setLoading(true);
        router.reload({
            data: { cursor: nextCursor },
            only: ['entries', 'nextCursor'],
            preserveUrl: true,
            onFinish: () => setLoading(false),
        });
    };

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
                {nextCursor !== null && (
                    <div className="mt-6 flex justify-center">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={loading}
                            onClick={loadMore}
                        >
                            {t('audit.more')}
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}
