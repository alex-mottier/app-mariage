import { Head } from '@inertiajs/react';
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
    return (
        <>
            <Head title={t('admin.weddings.title')} />
            <h1 className="text-2xl font-semibold">
                {t('admin.weddings.title')}
            </h1>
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
                            <span className="min-w-0 truncate font-medium">
                                {names(wedding)}
                            </span>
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
