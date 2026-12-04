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
import { home } from '@/routes/wedding';

/**
 * Entrées du back-office (ux.md, « Architecture de l'information »). Une entrée sans route n'est PAS affichée (« caché,
 * pas grisé », design.md §11.1) : la tâche qui livre la page donne son `href` ici, et l'entrée apparaît. `primary` :
 * dans la barre basse mobile (4 entrées) ; les autres vont dans « Plus ». `shortcut` : la lettre de `G` puis… (une
 * seule fois par lettre).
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
    href: string;
    primary: boolean;
    shortcut: string;
};

type PlannedEntry = Omit<ShellNavItem, 'href'> & {
    href: (slug: string | null) => string | null;
};

const planned: readonly PlannedEntry[] = [
    {
        key: 'home',
        icon: LayoutGrid,
        href: (slug) => (slug === null ? dashboard().url : home(slug).url),
        primary: true,
        shortcut: 'a',
    },
    {
        key: 'guests',
        icon: Users,
        href: () => null,
        primary: true,
        shortcut: 'i',
    },
    {
        key: 'events',
        icon: CalendarDays,
        href: () => null,
        primary: true,
        shortcut: 'e',
    },
    {
        key: 'site',
        icon: Globe,
        href: () => null,
        primary: true,
        shortcut: 's',
    },
    {
        key: 'planning',
        icon: ListChecks,
        href: () => null,
        primary: false,
        shortcut: 'p',
    },
    {
        key: 'settings',
        icon: Settings,
        href: () => null,
        primary: false,
        shortcut: 'r',
    },
];

/** Les entrées dont la page existe, avec leur adresse pour le mariage ouvert (`slug`) ou hors mariage (`null`). */
export function shellNavFor(slug: string | null): ShellNavItem[] {
    return planned.flatMap((entry) => {
        const href = entry.href(slug);

        return href === null ? [] : [{ ...entry, href }];
    });
}

/**
 * Les pages à montrer : celles du mariage ouvert ; sans mariage ouvert, celles du compte (l'accueil) seulement pour un
 * compte sans mariage. Un compte à plusieurs mariages hors d'un mariage n'a que « Mes mariages » (lanceur).
 */
export function pagesFor(
    slug: string | null,
    weddingCount: number,
): ShellNavItem[] {
    if (slug !== null) {
        return shellNavFor(slug);
    }

    return weddingCount === 0 ? shellNavFor(null) : [];
}
