import { t } from '@/i18n';

type Household = App.Domains.Guests.Public.Data.HouseholdData;

/**
 * Module à part du panneau : le registre des panneaux (`shell/panels.ts`) est chargé avec le back-office entier, alors que
 * le panneau (formulaire, dialogue) l'est à la demande. Le titre est donc le seul morceau importé tout de suite, avec ses deux textes dans le dictionnaire du back-office (pas celui des invités, chargé à la demande).
 */
/** Titre de la fiche : le nom du foyer chargé par la page, « Nouveau foyer » pour un panneau sans identifiant. */
export function householdPanelTitle(
    id: string | null,
    props: Readonly<Record<string, unknown>> | undefined,
): string {
    if (id === null) {
        return t('shell.panel.household.new');
    }

    const household = props?.household as Household | null | undefined;

    return household?.id === id
        ? household.name
        : t('shell.panel.household.title');
}
