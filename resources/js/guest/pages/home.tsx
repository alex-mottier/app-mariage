import { Head } from '@inertiajs/react';
import { t } from '@/guest/i18n';

type Props = { wedding: App.Http.Data.GuestWeddingData };

export default function Home({ wedding }: Props) {
    return (
        <>
            <Head title={t('guest.home.title')} />
            <h1 className="text-2xl font-semibold">{t('guest.home.title')}</h1>
            <p className="mt-2 text-muted-foreground">
                {t('guest.home.intro')}
            </p>
            <p className="mt-6 text-sm text-muted-foreground">
                {t('guest.home.wedding', { slug: wedding.slug })}
            </p>
        </>
    );
}
