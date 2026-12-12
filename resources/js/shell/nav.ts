import {
    CalendarDays,
    Globe,
    House,
    ListChecks,
    Settings,
    UserRoundCog,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { dashboard } from '@/routes';
import { events, guests, home, team } from '@/routes/wedding';

/**
 * Entrées du back-office (ux.md, « Architecture de l'information »). Une entrée sans route n'est PAS affichée (« caché,
 * pas grisé », design.md §11.1) : la tâche qui livre la page donne son `href` ici, et l'entrée apparaît. `primary` :
 * dans la barre basse mobile (4 entrées) ; les autres vont dans « Plus ». `shortcut` : la lettre de `G` puis… (une
 * seule fois par lettre). `permission` : la permission que la route exige (`can:<permission>`, S9) ; l'entrée est
 * masquée (jamais grisée) sans elle, mais seule la route décide : cacher n'est qu'un confort (m36).
 */
export type ShellNavKey =
    | 'home'
    | 'guests'
    | 'events'
    | 'site'
    | 'planning'
    | 'team'
    | 'settings';

export type ShellNavItem = {
    key: ShellNavKey;
    icon: LucideIcon;
    href: string;
    primary: boolean;
    shortcut: string;
    permission: App.Domains.Access.Public.Permission | null;
};

/** Ce que sait faire le compte dans le mariage ouvert (`useCan()`). */
export type CanDo = (permission: string) => boolean;

type PlannedEntry = Omit<ShellNavItem, 'href'> & {
    href: (slug: string | null) => string | null;
};

const planned: readonly PlannedEntry[] = [
    {
        key: 'home',
        icon: House,
        href: (slug) => (slug === null ? dashboard().url : home(slug).url),
        primary: true,
        shortcut: 'a',
        permission: null,
    },
    {
        key: 'guests',
        icon: Users,
        href: (slug) => (slug === null ? null : guests(slug).url),
        primary: true,
        shortcut: 'i',
        permission: 'guests.view',
    },
    {
        key: 'events',
        icon: CalendarDays,
        href: (slug) => (slug === null ? null : events(slug).url),
        primary: true,
        shortcut: 'e',
        permission: 'events.manage',
    },
    {
        key: 'site',
        icon: Globe,
        href: () => null,
        primary: true,
        shortcut: 's',
        permission: null,
    },
    {
        key: 'planning',
        icon: ListChecks,
        href: () => null,
        primary: false,
        shortcut: 'p',
        permission: null,
    },
    {
        key: 'team',
        icon: UserRoundCog,
        href: (slug) => (slug === null ? null : team(slug).url),
        primary: false,
        shortcut: 'q',
        permission: 'team.manage',
    },
    {
        key: 'settings',
        icon: Settings,
        href: () => null,
        primary: false,
        shortcut: 'r',
        permission: null,
    },
];

/**
 * Les entrées dont la page existe, avec leur adresse pour le mariage ouvert (`slug`) ou hors mariage (`null`), et que le
 * compte a le droit de voir (`can`, sans lui rien de protégé : « caché, pas grisé »).
 */
export function shellNavFor(slug: string | null, can: CanDo): ShellNavItem[] {
    return planned.flatMap((entry) => {
        const href = entry.href(slug);

        if (
            href === null ||
            (entry.permission !== null && !can(entry.permission))
        ) {
            return [];
        }

        return [{ ...entry, href }];
    });
}

/**
 * Les pages à montrer : celles du mariage ouvert ; sans mariage ouvert, celles du compte (l'accueil) seulement pour un
 * compte sans mariage. Un compte à plusieurs mariages hors d'un mariage n'a que « Mes mariages » (lanceur).
 */
export function pagesFor(
    slug: string | null,
    weddingCount: number,
    can: CanDo,
): ShellNavItem[] {
    if (slug !== null) {
        return shellNavFor(slug, can);
    }

    return weddingCount === 0 ? shellNavFor(null, can) : [];
}
