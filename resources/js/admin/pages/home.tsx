import { Form, Head } from '@inertiajs/react';
import { t } from '@/admin/i18n';

export default function Home() {
    return (
        <>
            <Head title={t('admin.title')} />
            <h1 className="text-2xl font-semibold">{t('admin.title')}</h1>
            <p className="mt-2 text-muted-foreground">
                {t('admin.home.intro')}
            </p>
            <Form action="/logout" method="post" className="mt-6">
                <button
                    type="submit"
                    data-test="admin-logout"
                    className="rounded-md border border-border px-4 py-2 text-sm font-medium"
                >
                    {t('admin.logout')}
                </button>
            </Form>
        </>
    );
}
