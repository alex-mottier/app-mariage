import { Head, Link } from '@inertiajs/react';
import { buttonVariants } from '@/components/ui/button';
import { t } from '@/access-link/t';
import { home } from '@/routes';

/** Refus d'un lien d'accès (22c2) : une seule page pour un lien inconnu, expiré ou déjà utilisé, sans dire lequel (aucun oracle). */
export default function AccessLinkUnusable() {
    return (
        <>
            <Head title={t('accessLink.unusable.head')}>
                <meta name="robots" content="noindex, nofollow, noarchive" />
            </Head>

            <div className="space-y-6 text-center">
                <p className="text-sm text-muted-foreground">
                    {t('accessLink.unusable.help')}
                </p>
                <Link
                    href={home()}
                    className={buttonVariants({ variant: 'outline' })}
                >
                    {t('accessLink.unusable.home')}
                </Link>
            </div>
        </>
    );
}

AccessLinkUnusable.layout = {
    title: t('accessLink.unusable.title'),
    description: t('accessLink.unusable.description'),
};
