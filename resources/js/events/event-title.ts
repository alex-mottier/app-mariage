import { panelTitleOf } from '@/shell/panel-title';

/** Titre de la fiche d'un événement : son nom, « Nouvel événement » pour un panneau sans identifiant. Module à part du panneau (voir `household-title.ts`). */
export const eventPanelTitle =
    panelTitleOf<App.Domains.Core.Public.Data.EventData>(
        'event',
        'shell.panel.event.new',
        'shell.panel.event.title',
        (event) => event.name,
    );
