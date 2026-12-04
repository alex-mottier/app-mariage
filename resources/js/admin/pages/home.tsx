import { Head } from '@inertiajs/react';
import { t } from '@/admin/i18n';

export default function Home() {
    return (
        <>
            <Head title={t('admin.title')} />
            <h1 className="text-2xl font-semibold">{t('admin.title')}</h1>
            <p className="mt-2 text-muted-foreground">
                {t('admin.home.intro')}
            </p>
        </>
    );
}
