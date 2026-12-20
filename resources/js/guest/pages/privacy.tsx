import { Head, Link } from '@inertiajs/react';
import { t } from '@/guest/i18n';

type Props = {
    wedding: App.Http.Data.GuestWeddingData;
    privacy: App.Http.Data.GuestPrivacyData;
};

const CONSENT_TITLES: Record<
    string,
    | 'guest.privacy.consent.health_allergies'
    | 'guest.privacy.consent.health_on_behalf'
> = {
    health_allergies: 'guest.privacy.consent.health_allergies',
    health_on_behalf: 'guest.privacy.consent.health_on_behalf',
};

const SECTIONS = ['data', 'health', 'rights'] as const;

function formatDay(day: string): string {
    return new Intl.DateTimeFormat('fr-CH', { dateStyle: 'long' }).format(
        new Date(`${day}T12:00:00`),
    );
}

function coupleNamesOf({
    partnerOne,
    partnerTwo,
}: App.Http.Data.GuestWeddingData): string | null {
    if (partnerOne && partnerTwo) {
        return t('guest.home.namesJoin', { one: partnerOne, two: partnerTwo });
    }

    return partnerOne || partnerTwo || null;
}

export default function Privacy({ wedding, privacy }: Props) {
    const coupleNames = coupleNamesOf(wedding);

    return (
        <>
            <Head title={t('guest.privacy.title')} />
            <h1 className="font-display text-2xl font-semibold">
                {t('guest.privacy.title')}
            </h1>
            <p className="mt-2 rounded-md border border-border px-3 py-2 text-sm text-muted-foreground">
                {t('guest.privacy.draft')}
            </p>
            <p className="mt-4 text-muted-foreground">
                {t('guest.privacy.intro')}
            </p>
            <section className="mt-8" aria-labelledby="privacy-who">
                <h2 id="privacy-who" className="text-lg font-medium">
                    {t('guest.privacy.who.title')}
                </h2>
                <p className="mt-2 text-muted-foreground">
                    {coupleNames
                        ? t('guest.privacy.who.bodyNames', {
                              names: coupleNames,
                          })
                        : t('guest.privacy.who.body')}
                </p>
            </section>
            {SECTIONS.map((key) => (
                <section
                    key={key}
                    className="mt-8"
                    aria-labelledby={`privacy-${key}`}
                >
                    <h2 id={`privacy-${key}`} className="text-lg font-medium">
                        {t(`guest.privacy.${key}.title`)}
                    </h2>
                    <p className="mt-2 text-muted-foreground">
                        {t(`guest.privacy.${key}.body`)}
                    </p>
                </section>
            ))}
            {privacy.consents.length > 0 && (
                <section className="mt-8" aria-labelledby="privacy-consents">
                    <h2 id="privacy-consents" className="text-lg font-medium">
                        {t('guest.privacy.consents.title')}
                    </h2>
                    {privacy.consents.map((consent) => (
                        <figure key={consent.purpose} className="mt-4">
                            <figcaption className="font-medium">
                                {t(
                                    CONSENT_TITLES[consent.purpose] ??
                                        'guest.privacy.consents.title',
                                )}
                            </figcaption>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('guest.privacy.consents.version', {
                                    version: String(consent.version),
                                    day: formatDay(consent.publishedOn),
                                })}
                            </p>
                            <blockquote className="mt-2 border-l-2 border-border pl-3 text-muted-foreground">
                                {consent.body}
                            </blockquote>
                        </figure>
                    ))}
                </section>
            )}
            <Link
                href={privacy.home}
                className="mt-8 inline-flex min-h-11 items-center underline"
            >
                {t('guest.privacy.back')}
            </Link>
        </>
    );
}
