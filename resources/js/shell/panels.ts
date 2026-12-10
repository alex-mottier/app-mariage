import { lazy, type ComponentType } from 'react';
import { eventPanelTitle } from '@/events/event-title';
import { householdPanelTitle } from '@/guests/household-title';
import { personPanelTitle } from '@/guests/person-title';

/**
 * Registre des panneaux latéraux : `?panel=<type>[:<id>]` → définition. Chaque
 * tâche qui en a une (invité, fournisseur…) y inscrit la sienne : le titre (en-tête du panneau, focus à l'ouverture),
 * le contenu et, si besoin, un pied d'actions. Un type absent du registre affiche un message, jamais une page cassée.
 */
export type PanelComponentProps = { id: string | null };

export type PanelDefinition = {
    /**
     * Titre lisible de la fiche (déjà traduit) : « Foyer Rochat ». Reçoit les props de la page, d'où la fiche tire son nom
     * (la page charge la fiche demandée par `?panel=`).
     */
    title: (
        id: string | null,
        pageProps: Readonly<Record<string, unknown>>,
    ) => string;
    component: ComponentType<PanelComponentProps>;
    footer?: ComponentType<PanelComponentProps>;
};

export const panels: Readonly<Record<string, PanelDefinition>> = {
    household: {
        title: householdPanelTitle,
        // Formulaire et dialogue à la demande : l'entrée du back-office ne les porte pas (budget de poids).
        component: lazy(() =>
            import('@/guests/household-panel').then((module) => ({
                default: module.HouseholdPanel,
            })),
        ),
        footer: lazy(() =>
            import('@/guests/household-panel').then((module) => ({
                default: module.HouseholdPanelFooter,
            })),
        ),
    },
    person: {
        title: personPanelTitle,
        // Fiche d'une personne (tâche 24d) : formulaire à la demande, comme celui du foyer (budget de poids de l'entrée).
        component: lazy(() =>
            import('@/guests/person-panel').then((module) => ({
                default: module.PersonPanel,
            })),
        ),
        footer: lazy(() =>
            import('@/guests/person-panel').then((module) => ({
                default: module.PersonPanelFooter,
            })),
        ),
    },
    event: {
        title: eventPanelTitle,
        component: lazy(() =>
            import('@/events/event-panel').then((module) => ({
                default: module.EventPanel,
            })),
        ),
        footer: lazy(() =>
            import('@/events/event-panel').then((module) => ({
                default: module.EventPanelFooter,
            })),
        ),
    },
};
