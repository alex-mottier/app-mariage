import { Head, router, usePage } from '@inertiajs/react';
import { t } from '@/guest/i18n';

export default function Invitation() {
    const { url } = usePage();

    return (
        <>
            <Head title={t('guest.invitation.title')} />
            <h1 className="text-2xl font-semibold">
                {t('guest.invitation.title')}
            </h1>
            <p className="mt-2 text-muted-foreground">
                {t('guest.invitation.body')}
            </p>
            <button
                type="button"
                className="mt-6 inline-flex min-h-11 items-center rounded-md bg-primary px-5 text-primary-foreground"
                onClick={() => router.post(url.split('?')[0])}
            >
                {t('guest.invitation.open')}
            </button>
        </>
    );
}
