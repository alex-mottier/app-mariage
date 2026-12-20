import { Form, Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/access-link/t';

/**
 * Page « Accepter » d'un lien d'accès (22c2, S1) : l'ouvrir ne fait rien, seul ce bouton (un POST) consomme le lien. Le jeton
 * n'est dans aucune prop : le formulaire revient à l'adresse courante.
 */
export default function AccessLink() {
    const { url } = usePage();

    return (
        <>
            <Head title={t('accessLink.head')}>
                <meta name="robots" content="noindex, nofollow, noarchive" />
                <meta name="referrer" content="no-referrer" />
            </Head>

            <Form action={url} method="post" className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <p className="text-sm text-muted-foreground">
                            {t('accessLink.explain')}
                        </p>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="w-full"
                        >
                            {processing && <Spinner />}
                            {t('accessLink.accept')}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

AccessLink.layout = {
    title: t('accessLink.title'),
    description: t('accessLink.description'),
};
