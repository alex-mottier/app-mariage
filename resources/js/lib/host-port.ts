/**
 * Les routes sont liées à un hôte (ADR 003) : Wayfinder génère donc des URL absolues sans port (`//app.exemple.test/login`).
 * En production (443) c'est exact ; en local derrière un autre port (8443), le navigateur perdrait ce port et toute
 * navigation Inertia échouerait. Les URL générées ne désignent que des hôtes de la pile (jamais un site tiers) et tous
 * partagent le port de la page courante : on le leur ajoute à l'exécution, sauf si l'URL en porte déjà un.
 */
export function withCurrentPort(
    url: string,
    port: string | null = currentPort(),
): string {
    if (!port || !url.startsWith('//')) {
        return url;
    }

    const authorityEnd = url.slice(2).search(/[/?#]/);
    const authority =
        authorityEnd === -1 ? url.slice(2) : url.slice(2, 2 + authorityEnd);

    if (authority.includes(':')) {
        return url;
    }

    return `//${authority}:${port}${url.slice(2 + authority.length)}`;
}

function currentPort(): string | null {
    return typeof window === 'undefined' ? null : window.location.port || null;
}
