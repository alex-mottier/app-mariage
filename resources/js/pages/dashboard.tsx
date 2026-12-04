import { Head } from '@inertiajs/react';
import { t } from '@/i18n';
import { dashboard } from '@/routes';

export default function Dashboard() {
    return (
        <>
            <Head title={t('dashboard.title')} />
            <div className="flex flex-col gap-2 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    {t('dashboard.title')}
                </h1>
                <p>{t('dashboard.welcome')}</p>
                <p className="text-sm text-muted-foreground">
                    {t('dashboard.empty')}
                </p>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: t('dashboard.title'),
            href: dashboard(),
        },
    ],
};
