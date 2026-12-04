import { t } from '@/home/t';

/** Une phrase dont le nombre est mis en valeur (`--primary`, design.md §11.5) ; `highlight` est null quand il n'y en a pas. */
export type TitleParts = {
    before: string;
    highlight: string | null;
    after: string;
};

const MARK = '\u0000';

function around(
    key: 'home.title.days' | 'home.title.pastDays',
    count: number,
): TitleParts {
    const [before, after] = t(key, { count: MARK }).split(MARK);

    return { before, highlight: String(count), after };
}

/** Le titre de l'Accueil d'après les jours restants (négatif : passé ; null : sans date). */
export function titleParts(days: number | null): TitleParts {
    const plain = (text: string): TitleParts => ({
        before: text,
        highlight: null,
        after: '',
    });

    if (days === null) {
        return plain(t('home.title.noDate'));
    }

    if (days === 0) {
        return plain(t('home.title.today'));
    }

    if (days === 1) {
        return plain(t('home.title.oneDay'));
    }

    if (days === -1) {
        return plain(t('home.title.pastOneDay'));
    }

    return days > 0
        ? around('home.title.days', days)
        : around('home.title.pastDays', -days);
}

/** Premier mot du nom du compte pour « Bonjour Léa » ; null s'il n'y en a pas. */
export function firstName(name: string | undefined): string | null {
    const word = name?.trim().split(/\s+/)[0] ?? '';

    return word === '' ? null : word;
}

/** « vendredi 4 décembre ». */
export function formatToday(today: Date): string {
    return new Intl.DateTimeFormat('fr-CH', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(today);
}

/** « 14 mai » ou « 13 juin 2027 » depuis `Y-m-d`. */
export function formatMilestoneDate(date: string, withYear: boolean): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Intl.DateTimeFormat('fr-CH', {
        day: 'numeric',
        month: 'long',
        ...(withYear ? { year: 'numeric' } : {}),
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month - 1, day)));
}
