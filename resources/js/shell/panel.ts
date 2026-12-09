/**
 * Panneau latéral piloté par l'URL (ux.md : « toutes les fiches » s'ouvrent à droite). L'état est le paramètre
 * `?panel=<type>` ou `?panel=<type>:<id>` : partageable, restauré par le bouton retour, aucun état local à
 * synchroniser. La valeur vient de l'URL donc d'un tiers : elle est validée avant tout usage (motif strict) et n'est
 * jamais injectée comme HTML.
 */
export const PANEL_PARAM = 'panel';

const PANEL_PATTERN = /^([a-z][a-z0-9-]{0,31})(?::([A-Za-z0-9-]{1,64}))?$/;

export type PanelRef = { type: string; id: string | null };

export function parsePanel(search: string): PanelRef | null {
    const raw = new URLSearchParams(search).get(PANEL_PARAM);
    const match = raw === null ? null : PANEL_PATTERN.exec(raw);

    return match === null ? null : { type: match[1], id: match[2] ?? null };
}

/** URL relative (chemin + requête + ancre) avec le panneau ouvert, ou refermé si `panel` est null. Jamais `//hôte`. */
export function withPanel(url: string, panel: PanelRef | null): string {
    const target = new URL(url, 'http://shell.invalid');

    if (panel === null) {
        target.searchParams.delete(PANEL_PARAM);
    } else {
        target.searchParams.set(
            PANEL_PARAM,
            panel.id === null ? panel.type : `${panel.type}:${panel.id}`,
        );
    }

    // `new URL('/a/..//evil.com', base).pathname` vaut `//evil.com` : un navigateur lirait `//hôte` comme une adresse
    // d'un autre site. Le chemin rendu ne commence donc jamais par deux barres.
    const path = target.pathname.replace(/^\/{2,}/, '/');

    return `${path}${target.search}${target.hash}`;
}
