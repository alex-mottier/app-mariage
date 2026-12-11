import { router } from '@inertiajs/react';
import { t } from '@/guest/i18n';

/** « Ce n’est pas vous ? » : POST vers l’adresse fournie par le serveur (jamais écrite en dur ici, m122). */
export function NotYouButton({ url }: { url: string }) {
    return (
        <button
            type="button"
            className="mt-1 inline-flex min-h-12 items-center text-lg text-muted-foreground underline underline-offset-4 hover:text-foreground"
            onClick={() => router.post(url)}
        >
            {t('guest.greeting.notYou')}
        </button>
    );
}
