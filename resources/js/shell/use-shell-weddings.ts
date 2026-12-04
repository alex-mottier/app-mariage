import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { readPrevious, recordVisit } from '@/shell/previous-wedding';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { index as weddingsIndex } from '@/routes/weddings';
import { currentWeddingSlug } from '@/shell/wedding-switcher';
import type { ShellWedding } from '@/shell/weddings';

type WeddingsProps = { weddings: ShellWedding[] };

/** `sessionStorage` peut lever (mode privé, stockage refusé) : « Revenir au précédent » disparaît, rien d'autre. */
function tabStorage(): Storage | null {
    try {
        return window.sessionStorage;
    } catch {
        return null;
    }
}

/**
 * Les mariages du compte (prop partagée `weddings`, `ListUserWeddings`) et le mariage du contexte : celui de l'URL
 * (`/w/{slug}`), ou l'unique mariage d'un compte qui n'en a qu'un (identité toujours visible, aucun sélecteur). Un
 * compte à plusieurs mariages hors d'un mariage (lanceur, réglages) n'a pas de mariage de contexte.
 */
export function useShellWeddings() {
    const { weddings } = usePage<WeddingsProps>().props;
    const { url } = usePage();
    const urlSlug = currentWeddingSlug(url);
    const current =
        weddings.find((wedding) => wedding.slug === urlSlug) ??
        (urlSlug === null && weddings.length === 1 ? weddings[0] : null);
    const [today] = useState(() => new Date());
    const { isCurrentUrl } = useCurrentUrl();

    return {
        weddings,
        current,
        currentSlug: current?.slug ?? null,
        multi: weddings.length > 1,
        /** Sur « Mes mariages » : la page de choix, sans barre latérale (le rail la remplace). */
        onLauncher: isCurrentUrl(weddingsIndex()),
        today,
    };
}

/** Retient le mariage ouvert (d'après l'URL) pour « Revenir au précédent » ; à poser une fois, dans la coquille. */
export function useRecordWeddingVisit(): void {
    const { weddings } = useShellWeddings();
    const { url } = usePage();
    const urlSlug = currentWeddingSlug(url);
    const known = urlSlug !== null && weddings.some((w) => w.slug === urlSlug);

    useEffect(() => {
        const storage = tabStorage();

        if (known && urlSlug !== null && storage !== null) {
            recordVisit(storage, urlSlug);
        }
    }, [known, urlSlug]);
}

/** Le mariage à proposer pour « Revenir au précédent », lu au moment de l'appel (à l'ouverture de la palette). */
export function readPreviousWedding(
    slugs: readonly string[],
    currentSlug: string | null,
): string | null {
    const storage = tabStorage();

    return storage === null ? null : readPrevious(storage, slugs, currentSlug);
}
