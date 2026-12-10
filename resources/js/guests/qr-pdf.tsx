import { router, usePage } from '@inertiajs/react';
import { Download, FileText, QrCode } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/guests/t';
import { download, store } from '@/routes/wedding/qr-pdf';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type QrPdfProps = {
    qrPdf: App.Domains.Export.Public.Data.QrPdfData | null;
    errors?: Record<string, string>;
};

/** Délai entre deux relectures de l'état tant que le PDF se prépare. */
export const QR_PDF_POLL_MS = 2000;

/** Date limite du PDF, en français, avec l'heure : il expire 48 h après sa génération. */
export function expiryText(iso: string | null): string {
    return iso === null
        ? ''
        : new Date(iso).toLocaleString('fr-CH', {
              dateStyle: 'long',
              timeStyle: 'short',
          });
}

function householdsText(count: number): string {
    return count === 1
        ? t('guests.qrPdf.readyOneHousehold')
        : t('guests.qrPdf.readyHouseholds', { count });
}

function skippedText(count: number): string | null {
    if (count === 0) {
        return null;
    }

    return count === 1
        ? t('guests.qrPdf.skippedOne')
        : t('guests.qrPdf.skipped', { count });
}

/**
 * PDF des QR des foyers sur l'écran des invités (tâche 29, S16) : « Générer le PDF des QR », état « en préparation »
 * (l'état se relit tout seul, sans recharger la page), puis téléchargement par la route authentifiée. Rendu seulement pour
 * qui a `wedding.export` (la page ne le monte pas sinon). Un foyer sans lien actif n'est pas dans le PDF : on le dit, on ne
 * crée jamais de lien à sa place. Aucun lien n'apparaît ici : l'état seulement.
 */
export function QrPdfSection() {
    const { qrPdf, errors } = usePage<QrPdfProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [sending, setSending] = useState(false);
    const preparing =
        qrPdf?.status === 'queued' || qrPdf?.status === 'processing';

    useEffect(() => {
        if (!preparing) {
            return;
        }

        const timer = setInterval(
            () => router.reload({ only: ['qrPdf'] }),
            QR_PDF_POLL_MS,
        );

        return () => clearInterval(timer);
    }, [preparing]);

    const generate = () =>
        router.post(
            store.url(slug),
            {},
            {
                preserveScroll: true,
                only: ['qrPdf', 'errors'],
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    const ready = qrPdf?.status === 'ready';
    const skipped = qrPdf === null ? null : skippedText(qrPdf.skipped);

    return (
        <section
            className="mb-6 rounded-lg border bg-card p-4 md:p-5"
            aria-labelledby="qr-pdf-title"
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="max-w-xl min-w-0">
                    <h2
                        id="qr-pdf-title"
                        className="flex items-center gap-2 text-base font-semibold"
                    >
                        <QrCode className="size-4" aria-hidden="true" />
                        {t('guests.qrPdf.title')}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('guests.qrPdf.intro')}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {ready && (
                        <a
                            href={download.url({
                                wedding: slug,
                                export: qrPdf.id,
                            })}
                            className={buttonVariants()}
                        >
                            <Download aria-hidden="true" />
                            {t('guests.qrPdf.download')}
                        </a>
                    )}
                    <Button
                        type="button"
                        variant={ready ? 'outline' : 'default'}
                        disabled={sending || preparing}
                        onClick={generate}
                    >
                        <FileText aria-hidden="true" />
                        {ready
                            ? t('guests.qrPdf.regenerate')
                            : t('guests.qrPdf.generate')}
                    </Button>
                </div>
            </div>
            <div className="mt-3 space-y-1 text-sm" aria-live="polite">
                {preparing && (
                    <p className="flex items-center gap-2 text-muted-foreground">
                        <Spinner aria-hidden="true" role="presentation" />
                        {t('guests.qrPdf.preparing')}
                    </p>
                )}
                {ready && (
                    <>
                        <p>
                            {t('guests.qrPdf.ready', {
                                households: householdsText(qrPdf.households),
                                date: expiryText(qrPdf.expiresAt),
                            })}
                        </p>
                        <p className="text-muted-foreground">
                            {t('guests.qrPdf.sensitive')}
                        </p>
                    </>
                )}
                {qrPdf?.status === 'expired' && (
                    <p className="text-muted-foreground">
                        {t('guests.qrPdf.expired')}
                    </p>
                )}
                {qrPdf?.status === 'failed' && (
                    <p className="text-destructive-foreground">
                        {t('guests.qrPdf.failed')}
                    </p>
                )}
                {skipped !== null && ready && (
                    <p className="text-muted-foreground">{skipped}</p>
                )}
                {errors?.qrPdf !== undefined && (
                    <p role="alert" className="text-destructive-foreground">
                        {errors.qrPdf}
                    </p>
                )}
            </div>
        </section>
    );
}
