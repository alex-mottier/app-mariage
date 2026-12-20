import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { t } from '@/admin/i18n';
type PlatformWeddingDetailData =
    App.Domains.Access.Public.Data.PlatformWeddingDetailData;

const dateFormat = new Intl.DateTimeFormat('fr-CH', {
    dateStyle: 'long',
    timeZone: 'UTC',
});

const dateTimeFormat = new Intl.DateTimeFormat('fr-CH', {
    dateStyle: 'long',
    timeStyle: 'short',
});

type AccessLink = { url: string; expiresAt: string };

// Le lien n'arrive que par le message éclair de la réponse qui suit l'émission : jamais dans les props, jamais relisible.
function readAccessLink(flash: unknown): AccessLink | null {
    if (typeof flash !== 'object' || flash === null) {
        return null;
    }

    const value: unknown = (flash as Record<string, unknown>).accessLink;

    if (typeof value !== 'object' || value === null) {
        return null;
    }

    const { url, expiresAt } = value as Record<string, unknown>;

    return typeof url === 'string' && typeof expiresAt === 'string'
        ? { url, expiresAt }
        : null;
}

function names(wedding: PlatformWeddingDetailData): string {
    const list = [wedding.partnerOne, wedding.partnerTwo].filter(
        (name): name is string => name !== null && name.trim() !== '',
    );

    return list.length === 0 ? wedding.slug : list.join(' & ');
}

function CopyableLink({ link }: { link: AccessLink }) {
    const [copied, setCopied] = useState(false);

    const copy = () => {
        void navigator.clipboard
            ?.writeText(link.url)
            .then(() => setCopied(true))
            .catch(() => setCopied(false));
    };

    return (
        <div
            role="status"
            data-test="admin-access-link"
            className="mt-4 rounded-md border border-border bg-accent p-4 text-accent-foreground"
        >
            <p className="text-sm font-medium">
                {t('admin.wedding.link.once')}
            </p>
            <label className="mt-3 block text-sm">
                {t('admin.wedding.link.label')}
                <input
                    readOnly
                    value={link.url}
                    data-test="admin-access-link-url"
                    onFocus={(event) => event.currentTarget.select()}
                    className="mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 font-mono text-sm text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                />
            </label>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    onClick={copy}
                    data-test="admin-access-link-copy"
                    className="inline-flex min-h-11 items-center rounded-md border border-border bg-background px-4 py-2 text-sm font-medium text-foreground"
                >
                    {t('admin.wedding.link.copy')}
                </button>
                <span
                    aria-live="polite"
                    data-test="admin-access-link-copied"
                    className="text-sm"
                >
                    {copied ? t('admin.wedding.link.copied') : ''}
                </span>
            </div>
            <p className="mt-3 text-sm">
                {t('admin.wedding.link.expires', {
                    date: dateTimeFormat.format(new Date(link.expiresAt)),
                })}
            </p>
        </div>
    );
}

export default function Wedding({
    wedding,
}: {
    wedding: PlatformWeddingDetailData;
}) {
    const { flash } = usePage();
    const link = readAccessLink(flash);

    return (
        <>
            <Head title={names(wedding)} />
            <p className="text-sm">
                <Link
                    href="/weddings"
                    data-test="admin-wedding-back"
                    className="inline-flex min-h-11 items-center underline underline-offset-4"
                >
                    {t('admin.wedding.back')}
                </Link>
            </p>
            <h1
                className="text-2xl font-semibold"
                data-test="admin-wedding-title"
            >
                {names(wedding)}
            </h1>
            <dl
                data-test="admin-wedding-details"
                className="mt-6 grid gap-x-6 gap-y-3 rounded-md border border-border p-4 text-sm sm:grid-cols-[max-content_1fr]"
            >
                <dt className="text-muted-foreground">
                    {t('admin.wedding.date')}
                </dt>
                <dd>
                    {wedding.date === null
                        ? t('admin.weddings.dateUndefined')
                        : dateFormat.format(
                              new Date(`${wedding.date}T00:00:00Z`),
                          )}
                </dd>
                <dt className="text-muted-foreground">
                    {t('admin.wedding.site')}
                </dt>
                <dd className="min-w-0 break-all">{wedding.siteUrl}</dd>
            </dl>
            <section className="mt-8" aria-labelledby="couple-link-title">
                <h2 id="couple-link-title" className="text-lg font-semibold">
                    {t('admin.wedding.link.title')}
                </h2>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('admin.wedding.link.intro')}
                </p>
                <Form
                    action={`/weddings/${wedding.slug}/access-link`}
                    method="post"
                    className="mt-4"
                >
                    {({ processing }) => (
                        <button
                            type="submit"
                            disabled={processing}
                            data-test="admin-access-link-generate"
                            className="inline-flex min-h-11 items-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-60"
                        >
                            {processing
                                ? t('admin.wedding.link.processing')
                                : t('admin.wedding.link.generate')}
                        </button>
                    )}
                </Form>
                {link && <CopyableLink link={link} />}
            </section>
        </>
    );
}
