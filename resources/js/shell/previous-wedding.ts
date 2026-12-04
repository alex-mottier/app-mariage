/**
 * « Revenir au précédent » (⌘K) : le mariage ouvert juste avant celui-ci, retenu pour l'onglet seulement
 * (`sessionStorage`, jamais envoyé au serveur). Les récents et épinglés par compte sont la tâche 18e. La valeur lue est
 * d'un tiers (le stockage du navigateur) : elle n'est utilisée que si c'est un slug de la liste des mariages du compte
 * (prop partagée), donc elle ne peut pas désigner un mariage auquel le compte n'appartient pas.
 */
export const PREVIOUS_WEDDING_KEY = 'shell.weddings';

type Memory = { current: string | null; previous: string | null };

type ReadableStorage = Pick<Storage, 'getItem'>;
type WritableStorage = ReadableStorage & Pick<Storage, 'setItem'>;

function isSlug(value: unknown): value is string {
    return typeof value === 'string' && /^[a-z0-9-]{1,63}$/.test(value);
}

function read(storage: ReadableStorage): Memory {
    try {
        const parsed: unknown = JSON.parse(
            storage.getItem(PREVIOUS_WEDDING_KEY) ?? 'null',
        );

        if (typeof parsed === 'object' && parsed !== null) {
            const { current, previous } = parsed as Record<string, unknown>;

            return {
                current: isSlug(current) ? current : null,
                previous: isSlug(previous) ? previous : null,
            };
        }
    } catch {
        // Valeur illisible : on repart de rien.
    }

    return { current: null, previous: null };
}

/** Note que `slug` est ouvert : l'ancien mariage ouvert devient « le précédent » (rien ne change si c'est le même). */
export function recordVisit(storage: WritableStorage, slug: string): Memory {
    const memory = read(storage);

    if (memory.current === slug) {
        return memory;
    }

    const next = { current: slug, previous: memory.current };

    try {
        storage.setItem(PREVIOUS_WEDDING_KEY, JSON.stringify(next));
    } catch {
        // Stockage plein ou refusé : « Revenir au précédent » disparaît, rien d'autre.
    }

    return next;
}

/**
 * Le mariage à proposer pour « Revenir au précédent » : sur un mariage, celui qu'on a ouvert avant lui ; hors mariage
 * (lanceur, réglages), le dernier ouvert. Rendu seulement s'il appartient au compte (`slugs`) et n'est pas le mariage
 * ouvert. Lecture pure : valable avant comme après `recordVisit` du mariage ouvert.
 */
export function readPrevious(
    storage: ReadableStorage,
    slugs: readonly string[],
    currentSlug: string | null,
): string | null {
    const memory = read(storage);
    const candidate =
        currentSlug !== null && memory.current === currentSlug
            ? memory.previous
            : memory.current;

    return candidate !== null &&
        candidate !== currentSlug &&
        slugs.includes(candidate)
        ? candidate
        : null;
}
