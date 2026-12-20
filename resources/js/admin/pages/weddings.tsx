import { Head, Link, usePage } from '@inertiajs/react';
import { t } from '@/admin/i18n';
type PlatformWeddingData = App.Domains.Access.Public.Data.PlatformWeddingData;

const dateFormat = new Intl.DateTimeFormat('fr-CH', {
    dateStyle: 'long',
    timeZone: 'UTC',
});

function names(wedding: PlatformWeddingData): string {
    const list = [wedding.partnerOne, wedding.partnerTwo].filter(
        (name): name is string => name !== null && name.trim() !== '',
    );

    return list.length === 0 ? wedding.slug : list.join(' & ');
}

function date(wedding: PlatformWeddingData): string {
    return wedding.date === null
        ? t('admin.weddings.dateUndefined')
        : dateFormat.format(new Date(`${wedding.date}T00:00:00Z`));
}

export default function Weddings({
    weddings,
}: {
    weddings: PlatformWeddingData[];
}) {
    const { flash } = usePage();
    const status = typeof flash.status === 'string' ? flash.status : null;

    return (
        <>
            <Head title={t('admin.weddings.title')} />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">
                    {t('admin.weddings.title')}
                </h1>
                <Link
                    href="/weddings/new"
                    data-test="admin-wedding-new"
                    className="inline-flex min-h-11 items-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                >
                    {t('admin.weddings.new')}
                </Link>
            </div>
            {status && (
                <p
                    role="status"
                    data-test="admin-wedding-created"
                    className="mt-4 rounded-md border border-border bg-accent px-4 py-2 text-sm text-accent-foreground"
                >
                    {status}
                </p>
            )}
            <p className="mt-2 text-muted-foreground">
                {t('admin.weddings.intro')}
            </p>
            {weddings.length === 0 ? (
                <p
                    data-test="admin-weddings-empty"
                    className="mt-6 rounded-md border border-dashed border-border p-6 text-sm text-muted-foreground"
                >
                    {t('admin.weddings.empty')}
                </p>
            ) : (
                <ul
                    data-test="admin-weddings"
                    className="mt-6 divide-y divide-border rounded-md border border-border"
                >
                    {weddings.map((wedding) => (
                        <li
                            key={wedding.slug}
                            data-test="admin-wedding"
                            className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-baseline sm:justify-between"
                        >
                            <Link
                                href={`/weddings/${wedding.slug}`}
                                data-test="admin-wedding-open"
                                className="min-w-0 truncate font-medium underline-offset-4 hover:underline"
                            >
                                {names(wedding)}
                            </Link>
                            <span className="text-sm text-muted-foreground tabular-nums">
                                {date(wedding)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
