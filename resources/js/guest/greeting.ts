import { t } from '@/guest/i18n';

/** « Marie », « Marie et Paul », « Marie, Paul et Léo » : liste de prénoms lue à voix haute. */
export function joinFirstNames(names: readonly string[]): string {
    const last = names.at(-1);

    if (last === undefined) {
        return '';
    }

    if (names.length === 1) {
        return last;
    }

    return t('guest.greeting.join', {
        head: names.slice(0, -1).join(t('guest.greeting.separator')),
        last,
    });
}

export function greetingText(names: readonly string[]): string | null {
    return names.length === 0
        ? null
        : t('guest.greeting.hello', { names: joinFirstNames(names) });
}
