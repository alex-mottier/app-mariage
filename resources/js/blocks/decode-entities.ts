const NAMED_ENTITIES: Record<string, string> = {
    amp: '&',
    lt: '<',
    gt: '>',
    quot: '"',
    apos: "'",
};

/**
 * Le serveur assainit le texte riche (S4) et en échappe les caractères spéciaux (`&amp;`, `&#64;`). Ce texte part dans un
 * nœud React (échappé à son tour, jamais interprété) : on rétablit seulement les caractères pour l'affichage. Une seule
 * passe, donc `&amp;lt;` s'affiche `&lt;` et jamais `<`.
 */
export function decodeEntities(text: string): string {
    return text.replace(
        /&(?:#(\d{1,6})|#x([0-9a-fA-F]{1,6})|(amp|lt|gt|quot|apos));/g,
        (match, decimal?: string, hex?: string, named?: string) => {
            if (named !== undefined) {
                return NAMED_ENTITIES[named];
            }

            const code = Number.parseInt(
                decimal ?? hex ?? '',
                decimal === undefined ? 16 : 10,
            );

            return code > 0 &&
                code <= 0x10ffff &&
                !(code >= 0xd800 && code <= 0xdfff)
                ? String.fromCodePoint(code)
                : match;
        },
    );
}

/**
 * Longueur d'un texte riche telle que les mariés la voient : balises retirées, entités décodées, en points de code. Même
 * règle que `RichTextLength` côté serveur (m398) : `&amp;` compte 1, jamais 5.
 */
export function visibleLength(text: string): number {
    return [...decodeEntities(text.replace(/<[^>]*>/g, ''))].length;
}
