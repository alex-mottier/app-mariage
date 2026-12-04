/**
 * Jetons de mise en page (ADR 005) : sans dépendance, donc importables par l'entrée invité comme par les définitions Zod.
 * Aucune valeur libre (pas de pixels) : chaque réglage est un élément d'une liste FERMÉE, la même dans le schéma, l'éditeur
 * et le rendu ; le rendu associe chaque jeton à une classe de l'échelle du thème (`views/section.tsx`).
 */

/** Répartitions de colonnes prédéfinies : ½-½, ⅓-⅔, ⅔-⅓, ⅓-⅓-⅓, ¼×4 (la part de chaque colonne, dans l'ordre). */
export const LAYOUTS = ['1', '1-1', '1-2', '2-1', '1-1-1', '1-1-1-1'] as const;
export type Layout = (typeof LAYOUTS)[number];

export const GAPS = ['none', 'sm', 'md', 'lg'] as const;
export const SPACES = ['none', 'sm', 'md', 'lg', 'xl'] as const;
export const WIDTHS = ['centered', 'full'] as const;
export const BACKGROUNDS = [
    'none',
    'surface',
    'muted',
    'primary',
    'accent',
    'image',
] as const;
export const MOBILE_ORDERS = ['normal', 'reverse'] as const;

/** Effets d'apparition CSS d'un bloc (coupés par `prefers-reduced-motion`, sans bibliothèque JS). */
export const REVEALS = ['none', 'fade', 'slide', 'zoom'] as const;
export type Reveal = (typeof REVEALS)[number];

export function isReveal(value: unknown): value is Reveal {
    return (REVEALS as readonly unknown[]).includes(value);
}

/** Une colonne = un champ `slot` de Puck ; quatre au plus. */
export const COLUMN_KEYS = [
    'column1',
    'column2',
    'column3',
    'column4',
] as const;
export const MAX_COLUMNS = COLUMN_KEYS.length;

/** Plus profond que section -> colonne -> sous-section -> colonne -> blocs est refusé (schéma Zod, schéma JSON, PHP). */
export const MAX_DEPTH = 3;

export function columnCount(layout: Layout): number {
    return layout.split('-').length;
}

/** Réglages communs à une section et à une sous-section, tels que les reçoit le rendu. */
export type LayoutProps = {
    layout: Layout;
    gap: (typeof GAPS)[number];
    spaceBefore: (typeof SPACES)[number];
    spaceAfter: (typeof SPACES)[number];
    background: (typeof BACKGROUNDS)[number];
    backgroundMedia?: string | undefined;
    width: (typeof WIDTHS)[number];
    mobileOrder: (typeof MOBILE_ORDERS)[number];
};

/**
 * Quand la répartition réduit le nombre de colonnes, le contenu des colonnes en trop est rangé à la fin de la dernière
 * colonne conservée : rien n'est perdu et le document reste valide (PHP refuse un contenu dans une colonne inutilisée).
 */
export function foldColumns<T extends Record<string, unknown>>(props: T): T {
    const used = columnCount(props.layout as Layout);
    const next: Record<string, unknown> = { ...props };
    let changed = false;

    for (const [index, key] of COLUMN_KEYS.entries()) {
        const items = props[key];

        if (index < used || !Array.isArray(items) || items.length === 0) {
            continue;
        }

        const target = COLUMN_KEYS[used - 1] as string;
        next[target] = [...(next[target] as unknown[]), ...items];
        next[key] = [];
        changed = true;
    }

    return changed ? (next as T) : props;
}
