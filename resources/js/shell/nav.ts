import {
    CalendarDays,
    Globe,
    LayoutGrid,
    ListChecks,
    Settings,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { dashboard } from '@/routes';

/**
 * Entrées du back-office (ux.md, « Architecture de l'information »). Le menu n'est jamais réordonné : une entrée sans
 * route (`href: null`) s'affiche désactivée jusqu'à la tâche qui la livre, puis reçoit son `href` ici. `primary` :
 * présente dans la barre basse mobile (4 entrées) ; les autres vont dans « Plus ».
 */
export type ShellNavKey =
    | 'home'
    | 'guests'
    | 'events'
    | 'site'
    | 'planning'
    | 'settings';

export type ShellNavItem = {
    key: ShellNavKey;
    icon: LucideIcon;
    href: string | null;
    primary: boolean;
};

export const shellNav: readonly ShellNavItem[] = [
    { key: 'home', icon: LayoutGrid, href: dashboard().url, primary: true },
    { key: 'guests', icon: Users, href: null, primary: true },
    { key: 'events', icon: CalendarDays, href: null, primary: true },
    { key: 'site', icon: Globe, href: null, primary: true },
    { key: 'planning', icon: ListChecks, href: null, primary: false },
    { key: 'settings', icon: Settings, href: null, primary: false },
];
