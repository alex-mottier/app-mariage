/**
 * Logique pure du shell autour des mariages du compte (tâche 18d) : nom affiché, monogramme, teinte, J−x, filtre,
 * groupes, raccourcis. Elle ne lit que le DTO `UserWeddingData` de la prop partagée `weddings` (`ListUserWeddings`) : ni
 * requête, ni stockage. L'ordre reçu est celui du serveur (date, puis slug) ; les épinglés (`pinRank`) et les récents
 * (`recentRank`) sont ceux **du compte** (tâche 18e, portés par son appartenance) : le rail, `G` puis un chiffre, la
 * palette et le sélecteur en tirent leur ordre.
 */
export type ShellWedding = App.Domains.Access.Public.Data.UserWeddingData;

export type WeddingGroupKey = 'pinned' | 'recent' | 'upcoming' | 'celebrated';

export type WeddingGroup = { key: WeddingGroupKey; items: ShellWedding[] };

/** Nombre de mariages atteignables par `G` puis un chiffre, et affichés dans le rail. */
export const SHORTCUT_COUNT = 9;

/** Nombre de mariages du groupe « Récents ». */
export const RECENT_COUNT = 3;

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

/** Texte cherché : prénoms, slug, lieu et année, sans accents ni casse. */
export function searchableText(wedding: ShellWedding): string {
    return normalizeText(
        `${weddingNames(wedding)} ${wedding.slug} ${wedding.venue ?? ''} ${wedding.date?.slice(0, 4) ?? ''}`,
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

/** Les épinglés du compte, dans l'ordre où il les a épinglés. */
export function pinnedWeddings(
    weddings: readonly ShellWedding[],
): ShellWedding[] {
    return weddings
        .filter((wedding) => wedding.pinRank !== null)
        .sort((a, b) => (a.pinRank ?? 0) - (b.pinRank ?? 0));
}

/** Les derniers mariages ouverts (non épinglés), le plus récent d'abord. */
export function recentWeddings(
    weddings: readonly ShellWedding[],
): ShellWedding[] {
    return weddings
        .filter(
            (wedding) =>
                wedding.pinRank === null && wedding.recentRank !== null,
        )
        .sort((a, b) => (a.recentRank ?? 0) - (b.recentRank ?? 0))
        .slice(0, RECENT_COUNT);
}

/**
 * « Épinglés » (dans l'ordre d'épinglage), « Récents » (les trois derniers ouverts), puis « À venir » (sans date comprise)
 * et « Célébrés » avec le reste, dans l'ordre reçu ; un mariage n'est que dans un groupe ; groupes vides omis.
 */
export function groupWeddings(
    weddings: readonly ShellWedding[],
    today: Date,
): WeddingGroup[] {
    const pinned = pinnedWeddings(weddings);
    const recent = recentWeddings(weddings);
    const placed = new Set([...pinned, ...recent]);
    const rest = weddings.filter((wedding) => !placed.has(wedding));
    const groups: WeddingGroup[] = [
        { key: 'pinned', items: pinned },
        { key: 'recent', items: recent },
        {
            key: 'upcoming',
            items: rest.filter((wedding) => !isCelebrated(wedding, today)),
        },
        {
            key: 'celebrated',
            items: rest.filter((wedding) => isCelebrated(wedding, today)),
        },
    ];

    return groups.filter((group) => group.items.length > 0);
}

/**
 * Les mariages du rail et de `G` puis `1`…`9` : les épinglés du compte, dans l'ordre où il les a épinglés (même un mariage
 * célébré). Tant que rien n'est épinglé, les neuf premiers non célébrés, par date : le rail et les raccourcis servent dès
 * le premier jour.
 */
export function shortcutWeddings(
    weddings: readonly ShellWedding[],
    today: Date,
): ShellWedding[] {
    const pinned = pinnedWeddings(weddings);

    return (
        pinned.length > 0
            ? pinned
            : weddings.filter((wedding) => !isCelebrated(wedding, today))
    ).slice(0, SHORTCUT_COUNT);
}
