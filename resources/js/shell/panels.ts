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

/** Composant d'un panneau chargé à la demande : le module n'entre dans la page qu'à l'ouverture du panneau (budget de poids). */
const lazyExport = <Key extends string>(
    load: () => Promise<Record<Key, ComponentType<PanelComponentProps>>>,
    key: Key,
) => lazy(() => load().then((module) => ({ default: module[key] })));

const household = () => import('@/guests/household-panel');
const person = () => import('@/guests/person-panel');
const event = () => import('@/events/event-panel');

export const panels: Readonly<Record<string, PanelDefinition>> = {
    household: {
        title: householdPanelTitle,
        // Formulaire et dialogue à la demande : l'entrée du back-office ne les porte pas (budget de poids).
        component: lazyExport(household, 'HouseholdPanel'),
        footer: lazyExport(household, 'HouseholdPanelFooter'),
    },
    // Fiche d'une personne (tâche 24d) : formulaire à la demande, comme celui du foyer.
    person: {
        title: personPanelTitle,
        component: lazyExport(person, 'PersonPanel'),
        footer: lazyExport(person, 'PersonPanelFooter'),
    },
    event: {
        title: eventPanelTitle,
        component: lazyExport(event, 'EventPanel'),
        footer: lazyExport(event, 'EventPanelFooter'),
    },
};
