import type { LucideIcon } from 'lucide-react';
import { t } from '@/i18n';
import type { ShellNavItem } from '@/shell/nav';
import {
    filterWeddings,
    groupWeddings,
    normalizeText,
    weddingNames,
    type ShellWedding,
} from '@/shell/weddings';

/**
 * Éléments de la palette ⌘K (tâche 18d). Aucune donnée n'est inventée : « Aller à » ne liste que les pages qui existent
 * (`shellNavFor`), « Mariages » que ceux de la prop partagée `weddings`. Suggestion, actions, invités et fournisseurs
 * arrivent avec leurs modules (planning, invités, recherche) en s'ajoutant ici.
 */
export type PaletteGroup = 'goto' | 'weddings';

export type PaletteItem = {
    id: string;
    group: PaletteGroup;
    label: string;
    /** Chemin ou URL d'une page du back-office. */
    href: string;
    icon?: LucideIcon;
    wedding?: ShellWedding;
    /** `G` puis cette touche. */
    shortcut?: string;
    /** Texte à droite, déjà prêt à afficher (ex. « J−191 »). */
    hint?: string;
    /** Texte réservé aux lecteurs d'écran (ex. « mariage actuel »). */
    srHint?: string;
    /** Le mariage ouvert : une coche remplace le texte de droite. */
    current?: boolean;
};

export type PaletteContext = {
    query: string;
    /** `weddings` : filtre `@` actif. */
    scope: 'weddings' | null;
    nav: readonly ShellNavItem[];
    weddings: readonly ShellWedding[];
    currentSlug: string | null;
    previousSlug: string | null;
    weddingsHref: string;
    weddingHref: (slug: string) => string;
    countdown: (wedding: ShellWedding) => string;
    today: Date;
    weddingsIcon: LucideIcon;
};

/** Combien de mariages la palette montre sans saisie. */
const WEDDINGS_WITHOUT_QUERY = 3;

function weddingItems(context: PaletteContext): PaletteItem[] {
    const items: PaletteItem[] = [];
    const query = context.query.trim();
    const previous = context.weddings.find(
        (wedding) => wedding.slug === context.previousSlug,
    );

    if (previous !== undefined && query === '') {
        items.push({
            id: 'previous',
            group: 'weddings',
            label: t('shell.search.previous', {
                names: weddingNames(previous),
            }),
            href: context.weddingHref(previous.slug),
            wedding: previous,
            hint: t('shell.search.previousHint'),
        });
    }

    // Les mariages célébrés après les autres (le tri reçu est par date, sans date en dernier).
    const ordered = groupWeddings(
        filterWeddings(context.weddings, query),
        context.today,
    ).flatMap((group) => group.items);

    for (const wedding of ordered) {
        items.push({
            id: `wedding-${wedding.slug}`,
            group: 'weddings',
            label: weddingNames(wedding),
            href: context.weddingHref(wedding.slug),
            wedding,
            hint:
                wedding.slug === context.currentSlug
                    ? undefined
                    : context.countdown(wedding),
            srHint:
                wedding.slug === context.currentSlug
                    ? t('shell.search.current')
                    : undefined,
            current: wedding.slug === context.currentSlug,
        });
    }

    return items;
}

/**
 * Éléments à afficher, dans l'ordre. Filtre `@` : seulement les mariages, « Revenir à … » en premier. Sans filtre ni
 * saisie : les pages, puis « Revenir à … » et les trois premiers mariages. Avec saisie : ce qui correspond.
 */
export function buildPaletteItems(context: PaletteContext): PaletteItem[] {
    const multi = context.weddings.length > 1;

    if (context.scope === 'weddings') {
        return multi ? weddingItems(context) : [];
    }

    const query = normalizeText(context.query.trim());
    const goto: PaletteItem[] = context.nav.map((item) => ({
        id: `goto-${item.key}`,
        group: 'goto',
        label: t(`shell.nav.${item.key}`),
        href: item.href,
        icon: item.icon,
        shortcut: item.shortcut,
    }));

    if (multi) {
        goto.push({
            id: 'goto-weddings',
            group: 'goto',
            label: t('shell.nav.weddings'),
            href: context.weddingsHref,
            icon: context.weddingsIcon,
            shortcut: 'm',
        });
    }

    const pages = goto.filter(
        (item) => query === '' || normalizeText(item.label).includes(query),
    );
    const weddings = multi ? weddingItems(context) : [];
    // « Revenir à … » compte en plus des trois mariages, seulement s'il est présent.
    const visibleCount =
        WEDDINGS_WITHOUT_QUERY + (weddings[0]?.id === 'previous' ? 1 : 0);

    return [
        ...pages,
        ...(query === '' ? weddings.slice(0, visibleCount) : weddings),
    ];
}
