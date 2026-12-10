import { Head, router } from '@inertiajs/react';
import { greetingText } from '@/guest/greeting';
import { t } from '@/guest/i18n';

type Props = {
    wedding: App.Http.Data.GuestWeddingData;
    household: App.Domains.Guests.Public.Data.HouseholdGreetingData | null;
};

function coupleNames({
    partnerOne,
    partnerTwo,
}: App.Http.Data.GuestWeddingData): string | null {
    if (partnerOne && partnerTwo) {
        return t('guest.home.namesJoin', { one: partnerOne, two: partnerTwo });
    }

    return partnerOne ?? partnerTwo;
}

export default function Home({ wedding, household }: Props) {
    const names = coupleNames(wedding);
    const title = names
        ? t('guest.home.titleNames', { names })
        : t('guest.home.title');
    const greeting = household ? greetingText(household.firstNames) : null;

    return (
        <>
            <Head title={title} />
            {greeting && (
                <div className="mb-8 border-b border-border pb-6">
                    <p className="font-display text-2xl">{greeting}</p>
                    <button
                        type="button"
                        className="mt-1 inline-flex min-h-11 items-center text-base text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        onClick={() => router.post('/non-merci')}
                    >
                        {t('guest.greeting.notYou')}
                    </button>
                </div>
            )}
            <h1 className="font-display text-2xl font-semibold">{title}</h1>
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
            {!household && (
                <section className="mt-8" aria-labelledby="invitation">
                    <h2 id="invitation" className="text-lg font-medium">
                        {t('guest.home.invitation.title')}
                    </h2>
                    <p className="mt-2 text-muted-foreground">
                        {t('guest.home.invitation.body')}
                    </p>
                </section>
            )}
        </>
    );
}
