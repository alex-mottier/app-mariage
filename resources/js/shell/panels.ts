import type { ComponentType } from 'react';

/**
 * Registre des panneaux latéraux : `?panel=<type>[:<id>]` → définition. Vide tant qu'aucune tâche n'a de fiche ; chaque
 * tâche qui en a une (invité, fournisseur…) y inscrit la sienne : le titre (en-tête du panneau, focus à l'ouverture),
 * le contenu et, si besoin, un pied d'actions. Un type absent du registre affiche un message, jamais une page cassée.
 */
export type PanelComponentProps = { id: string | null };

export type PanelDefinition = {
    /** Titre lisible de la fiche (déjà traduit) : « Foyer Rochat ». */
    title: (id: string | null) => string;
    component: ComponentType<PanelComponentProps>;
    footer?: ComponentType<PanelComponentProps>;
};

export const panels: Readonly<Record<string, PanelDefinition>> = {};
