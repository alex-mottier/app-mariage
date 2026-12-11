import { Head, Link } from '@inertiajs/react';
import { greetingText } from '@/guest/greeting';
import { t } from '@/guest/i18n';
import { NotYouButton } from '@/guest/not-you-button';

type Props = {
    wedding: App.Http.Data.GuestWeddingData;
    household: App.Domains.Guests.Public.Data.HouseholdGreetingData | null;
    rsvp: { open: boolean; answered: boolean } | null;
    routes: { forget: string; rsvp: string };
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

export default function Home({ wedding, household, rsvp, routes }: Props) {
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
                    <NotYouButton url={routes.forget} />
                    {rsvp && (
                        <Link
                            href={routes.rsvp}
                            className="mt-4 flex min-h-14 w-full items-center justify-center rounded-md bg-primary px-5 text-lg font-semibold text-primary-foreground"
                        >
                            {t(
                                !rsvp.open
                                    ? 'guest.home.answers'
                                    : rsvp.answered
                                      ? 'guest.home.edit'
                                      : 'guest.home.answer',
                            )}
                        </Link>
                    )}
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
