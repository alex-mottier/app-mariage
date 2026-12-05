import { useCan } from '@/hooks/use-can';
import { pagesFor, type ShellNavItem } from '@/shell/nav';

/**
 * Les pages du menu que le compte peut ouvrir (m36) : `pagesFor` filtré par les permissions du mariage ouvert (prop
 * partagée `can`). Toute la coquille (barre latérale, barre basse, ⌘K, raccourcis G) passe par ici : une page protégée
 * n'apparaît nulle part sans sa permission. C'est un confort ; la route refuse côté serveur.
 */
export function usePages(
    slug: string | null,
    weddingCount: number,
): ShellNavItem[] {
    return pagesFor(slug, weddingCount, useCan());
}
