import { panelTitleOf } from '@/shell/panel-title';

/** Titre de la fiche d'une personne : son nom, « Nouvel invité » pour un panneau sans identifiant (tâche 24d). */
export const personPanelTitle =
    panelTitleOf<App.Domains.Guests.Public.Data.PersonData>(
        'person',
        'shell.panel.person.new',
        'shell.panel.person.title',
        (person) =>
            [person.firstName, person.lastName].filter(Boolean).join(' '),
    );
