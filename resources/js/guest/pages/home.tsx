import { Head } from '@inertiajs/react';
import { t } from '@/guest/i18n';

type Props = { wedding: App.Http.Data.GuestWeddingData };

function coupleNames({
    partnerOne,
    partnerTwo,
}: App.Http.Data.GuestWeddingData): string | null {
    if (partnerOne && partnerTwo) {
        return t('guest.home.namesJoin', { one: partnerOne, two: partnerTwo });
    }

    return partnerOne ?? partnerTwo;
}

export default function Home({ wedding }: Props) {
    const names = coupleNames(wedding);
    const title = names
        ? t('guest.home.titleNames', { names })
        : t('guest.home.title');

    return (
        <>
            <Head title={title} />
            <h1 className="text-2xl font-semibold">{title}</h1>
            <p className="mt-2 text-muted-foreground">
                {t('guest.home.intro')}
            </p>
            <section className="mt-8" aria-labelledby="story">
                <h2 id="story" className="text-lg font-medium">
                    {t('guest.home.story.title')}
                </h2>
                <p className="mt-2 text-muted-foreground">
                    {t('guest.home.story.body')}
                </p>
            </section>
            <section className="mt-8" aria-labelledby="invitation">
                <h2 id="invitation" className="text-lg font-medium">
                    {t('guest.home.invitation.title')}
                </h2>
                <p className="mt-2 text-muted-foreground">
                    {t('guest.home.invitation.body')}
                </p>
            </section>
        </>
    );
}
