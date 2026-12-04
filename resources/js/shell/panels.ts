import type { ComponentType } from 'react';

/**
 * Registre des panneaux latéraux : `?panel=<type>[:<id>]` → composant. Vide à la livraison de la coquille ; chaque
 * tâche qui a une fiche (invité, fournisseur…) y inscrit la sienne. Un type absent du registre affiche un message,
 * jamais une page cassée.
 */
export type PanelComponentProps = { id: string | null };

export const panels: Readonly<
    Record<string, ComponentType<PanelComponentProps>>
> = {};
