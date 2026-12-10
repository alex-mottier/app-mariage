import { panelTitleOf } from '@/shell/panel-title';

/**
 * Titre de la fiche d'un foyer : le nom du foyer chargé par la page, « Nouveau foyer » pour un panneau sans identifiant.
 * Module à part du panneau : le registre des panneaux (`shell/panels.ts`) est chargé avec le back-office entier, alors que le
 * panneau (formulaire, dialogue) l'est à la demande ; ses deux textes sont dans le dictionnaire du back-office.
 */
export const householdPanelTitle =
    panelTitleOf<App.Domains.Guests.Public.Data.HouseholdData>(
        'household',
        'shell.panel.household.new',
        'shell.panel.household.title',
        (household) => household.name,
    );
