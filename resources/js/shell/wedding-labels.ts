import { t } from '@/i18n';
import {
    daysUntil,
    formatWeddingDate,
    weddingNames,
    type ShellWedding,
} from '@/shell/weddings';

/** « J−191 », « Aujourd’hui », « Célébré », ou null sans date. Jamais un chiffre inventé : tout vient de la date. */
export function countdownLabel(
    wedding: ShellWedding,
    today: Date,
): string | null {
    const days = daysUntil(wedding.date, today);

    if (days === null) {
        return null;
    }

    if (days < 0) {
        return t('shell.wedding.celebrated');
    }

    return days === 0
        ? t('shell.wedding.today')
        : t('shell.wedding.days', { count: days });
}

/** « 13 juin 2027, J−191 », ou « Date à définir ». */
export function weddingMeta(wedding: ShellWedding, today: Date): string {
    const date = formatWeddingDate(wedding.date);
    const countdown = countdownLabel(wedding, today);

    return date === null || countdown === null
        ? t('shell.wedding.dateToBeSet')
        : `${date}, ${countdown}`;
}

/** Nom accessible d'un bouton qui ouvre le sélecteur : « Léa & Marc, 13 juin 2027. Changer de mariage ». */
export function switcherLabel(wedding: ShellWedding): string {
    const date = formatWeddingDate(wedding.date);
    const names = weddingNames(wedding);

    return date === null
        ? t('shell.weddings.switcherNoDate', { names })
        : t('shell.weddings.switcher', { names, date });
}
