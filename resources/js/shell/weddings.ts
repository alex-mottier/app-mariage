/**
 * Logique pure du shell autour des mariages du compte (tâche 18d) : nom affiché, monogramme, teinte, J−x, filtre,
 * groupes, raccourcis. Elle ne lit que le DTO `UserWeddingData` de la prop partagée `weddings` (`ListUserWeddings`) : ni
 * requête, ni stockage. L'ordre reçu est celui du serveur (date, puis slug) ; la tâche 18e le remplacera par celui
 * des épinglés dans `shortcutWeddings` seulement.
 */
export type ShellWedding = App.Domains.Access.Public.Data.UserWeddingData;

export type WeddingGroupKey = 'upcoming' | 'celebrated';

export type WeddingGroup = { key: WeddingGroupKey; items: ShellWedding[] };

/** Nombre de mariages atteignables par `G` puis un chiffre, et affichés dans le rail. */
export const SHORTCUT_COUNT = 9;

/** Teintes disponibles (`wedding-tint-1` à `wedding-tint-5`, jetons `--chart-n`). */
const TINT_COUNT = 5;

export function normalizeText(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

/** « Léa & Marc », un seul prénom, ou le slug tant que les prénoms ne sont pas renseignés. */
export function weddingNames(wedding: ShellWedding): string {
    const names = [wedding.partnerOne, wedding.partnerTwo].filter(
        (name): name is string => name !== null && name.trim() !== '',
    );

    return names.length === 0 ? wedding.slug : names.join(' & ');
}

/** « L&M », une initiale, ou les deux premières lettres du slug : toujours du texte, jamais la teinte seule. */
export function weddingInitials(wedding: ShellWedding): string {
    const initials = [wedding.partnerOne, wedding.partnerTwo]
        .filter((name): name is string => name !== null && name.trim() !== '')
        .map((name) => Array.from(name.trim())[0].toUpperCase());

    return initials.length === 0
        ? wedding.slug.slice(0, 2).toUpperCase()
        : initials.join('&');
}

/** Teinte stable d'un mariage (1 à 5), tirée de son slug : la même partout, sans rien stocker. */
export function weddingTint(slug: string): number {
    let hash = 0;

    for (const char of slug) {
        hash = (hash * 31 + (char.codePointAt(0) ?? 0)) % 1_000_003;
    }

    return (hash % TINT_COUNT) + 1;
}

/** Jours entiers de `today` à la date (`Y-m-d`) ; négatif si passée ; null sans date valide. */
export function daysUntil(date: string | null, today: Date): number | null {
    const match = date === null ? null : /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);

    if (match === null) {
        return null;
    }

    const target = Date.UTC(
        Number(match[1]),
        Number(match[2]) - 1,
        Number(match[3]),
    );
    const start = Date.UTC(
        today.getFullYear(),
        today.getMonth(),
        today.getDate(),
    );

    return Math.round((target - start) / 86_400_000);
}

export function isCelebrated(wedding: ShellWedding, today: Date): boolean {
    const days = daysUntil(wedding.date, today);

    return days !== null && days < 0;
}

/** « 13 juin 2027 » (suisse romande), ou null sans date. */
export function formatWeddingDate(date: string | null): string | null {
    const match = date === null ? null : /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);

    if (match === null) {
        return null;
    }

    return new Intl.DateTimeFormat('fr-CH', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(
        new Date(
            Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])),
        ),
    );
}

/** Texte cherché : prénoms, slug et année, sans accents ni casse. */
export function searchableText(wedding: ShellWedding): string {
    return normalizeText(
        `${weddingNames(wedding)} ${wedding.slug} ${wedding.date?.slice(0, 4) ?? ''}`,
    );
}

export function filterWeddings(
    weddings: readonly ShellWedding[],
    query: string,
): ShellWedding[] {
    const needle = normalizeText(query.trim());

    return needle === ''
        ? [...weddings]
        : weddings.filter((wedding) =>
              searchableText(wedding).includes(needle),
          );
}

/** « À venir » (sans date comprise) puis « Célébrés », chaque groupe dans l'ordre reçu ; groupes vides omis. */
export function groupWeddings(
    weddings: readonly ShellWedding[],
    today: Date,
): WeddingGroup[] {
    const groups: WeddingGroup[] = [
        {
            key: 'upcoming',
            items: weddings.filter((wedding) => !isCelebrated(wedding, today)),
        },
        {
            key: 'celebrated',
            items: weddings.filter((wedding) => isCelebrated(wedding, today)),
        },
    ];

    return groups.filter((group) => group.items.length > 0);
}

/**
 * Les mariages du rail et de `G` puis `1`…`9`. Aujourd'hui : les neuf premiers non célébrés, par date. La tâche 18e les
 * remplace par les épinglés du compte, à cet endroit seulement.
 */
export function shortcutWeddings(
    weddings: readonly ShellWedding[],
    today: Date,
): ShellWedding[] {
    return weddings
        .filter((wedding) => !isCelebrated(wedding, today))
        .slice(0, SHORTCUT_COUNT);
}
