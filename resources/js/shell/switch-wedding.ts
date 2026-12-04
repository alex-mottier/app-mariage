import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { t } from '@/i18n';
import { home } from '@/routes/wedding';
import { weddingNames, type ShellWedding } from '@/shell/weddings';

/**
 * Ouvre l'Accueil du mariage choisi, puis l'annonce. Le toast part à la fin de la visite (`onSuccess`) : annoncé avant,
 * il dirait « mariage changé » alors que la page n'a pas encore changé, voire que la visite échoue.
 */
export function switchToWedding(picked: ShellWedding): void {
    router.visit(home(picked.slug), {
        onSuccess: () =>
            toast.message(
                t('shell.weddings.switched', { names: weddingNames(picked) }),
            ),
    });
}
