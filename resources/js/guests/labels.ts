import { t } from '@/guests/t';

/** « 5 invités dans 2 foyers. » : le nombre de personnes (hors filtres) puis celui des foyers. */
export function summaryText(people: number, households: number): string {
    return t('guests.summary', {
        people:
            people === 1
                ? t('guests.summary.onePerson')
                : t('guests.summary.people', { count: people }),
        households:
            households === 1
                ? t('guests.summary.oneHousehold')
                : t('guests.summary.households', { count: households }),
    });
}

/** Une liste de noms pour une cellule : séparés par une virgule, ou le tiret quand il n'y en a pas. */
export function joinNames(names: readonly string[]): string {
    return names.length === 0 ? t('guests.table.none') : names.join(', ');
}
