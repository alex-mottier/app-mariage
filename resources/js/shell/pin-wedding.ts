import { router } from '@inertiajs/react';
import { pin, unpin } from '@/routes/wedding';
import type { ShellWedding } from '@/shell/weddings';

/**
 * Épingle le mariage s'il ne l'est pas, le désépingle sinon (tâche 18e). POST seulement ; le serveur n'écrit que la
 * préférence du compte connecté. Seule la prop `weddings` est rechargée : les rangs arrivent avec la liste, le rail, le
 * sélecteur et la palette suivent sans autre état côté client.
 */
export function togglePin(wedding: ShellWedding): void {
    router.visit(
        wedding.pinRank === null ? pin(wedding.slug) : unpin(wedding.slug),
        { preserveScroll: true, preserveState: true, only: ['weddings'] },
    );
}
