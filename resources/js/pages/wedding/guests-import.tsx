import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import {
    MappingStep,
    ProgressStep,
    ResultStep,
    UploadStep,
} from '@/guests/import-steps';
import { t } from '@/guests/import-t';
import { guests as guestsRoute } from '@/routes/wedding';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type ImportProps = {
    importPage: App.Domains.Guests.Public.Data.GuestImportPageData;
};

/**
 * Import des invités depuis un tableur ou un copier-coller (tâche 25). Quatre étapes selon l'état de l'import
 * (`importPage.current`) : envoyer, vérifier les colonnes, attendre le job, lire le résultat. L'adresse porte
 * `?import=<id>`. Réservé à `guests.edit` : la route refuse les autres (403).
 */
export default function WeddingGuestsImport() {
    const { importPage } = usePage<ImportProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const current = importPage.current;

    return (
        <>
            <Head title={t('guests.import.pageTitle')} />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                <header className="mb-6 space-y-2">
                    <Link
                        href={guestsRoute(slug).url}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        {t('guests.import.back')}
                    </Link>
                    <h1 className="text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]">
                        {t('guests.import.title')}
                    </h1>
                </header>
                {current === null ? (
                    <UploadStep page={importPage} slug={slug} />
                ) : current.status === 'staged' ? (
                    <MappingStep
                        key={current.id}
                        current={current}
                        slug={slug}
                    />
                ) : current.status === 'queued' ||
                  current.status === 'processing' ? (
                    <ProgressStep />
                ) : (
                    <ResultStep current={current} slug={slug} />
                )}
            </div>
        </>
    );
}
