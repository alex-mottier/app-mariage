/** Un compte voit le sélecteur de mariage seulement s'il appartient à plus d'un mariage (ux.md). */
export function shouldShowWeddingSwitcher(
    weddings: ReadonlyArray<{ slug: string }>,
): boolean {
    return weddings.length > 1;
}

/** Slug du mariage ouvert, lu dans l'URL du back-office (`/w/{slug}…`) ; null hors d'un mariage. */
export function currentWeddingSlug(url: string): string | null {
    const match = /^\/w\/([^/?#]+)/.exec(url);

    return match ? decodeURIComponent(match[1]) : null;
}
