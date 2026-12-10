import { t } from '@/i18n';

type Person = App.Domains.Guests.Public.Data.PersonData;

/**
 * Module à part du panneau, comme `household-title.ts` : le registre des panneaux est chargé avec le back-office entier, le
 * panneau (formulaire) l'est à la demande. Le titre est le nom de la personne chargée par la page, « Nouvel invité » pour un
 * panneau sans identifiant.
 */
export function personPanelTitle(
    id: string | null,
    props: Readonly<Record<string, unknown>> | undefined,
): string {
    if (id === null) {
        return t('shell.panel.person.new');
    }

    const person = props?.person as Person | null | undefined;

    return person?.id === id
        ? [person.firstName, person.lastName].filter(Boolean).join(' ')
        : t('shell.panel.person.title');
}
