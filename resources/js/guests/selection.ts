/**
 * Sélection multiple de la liste des invités (tâche 26) : fonctions pures sur un ensemble d'identifiants de personnes.
 * Jamais de mutation : chaque fonction renvoie un nouvel ensemble.
 */
export type Selection = ReadonlySet<string>;

export const emptySelection: Selection = new Set();

export function toggle(selection: Selection, id: string): Selection {
    const next = new Set(selection);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    return next;
}

/** Tout ce qui est affiché est sélectionné ? (liste vide : non). */
export function allSelected(selection: Selection, ids: readonly string[]) {
    return ids.length > 0 && ids.every((id) => selection.has(id));
}

/** Coche tout ce qui est affiché, ou le décoche s'il l'est déjà ; ne touche pas aux lignes masquées par un filtre. */
export function toggleAll(
    selection: Selection,
    ids: readonly string[],
): Selection {
    const next = new Set(selection);

    for (const id of ids) {
        if (allSelected(selection, ids)) {
            next.delete(id);
        } else {
            next.add(id);
        }
    }

    return next;
}

/** Ne garde que les identifiants encore affichés (un filtre change la liste : une ligne masquée n'est plus sélectionnée). */
export function keepVisible(
    selection: Selection,
    ids: readonly string[],
): Selection {
    const visible = new Set(ids);

    return new Set([...selection].filter((id) => visible.has(id)));
}

/** Corps de la requête : les identifiants dans l'ordre de la liste, sans doublon. */
export function personIds(
    selection: Selection,
    ids: readonly string[],
): string[] {
    return ids.filter((id) => selection.has(id));
}
