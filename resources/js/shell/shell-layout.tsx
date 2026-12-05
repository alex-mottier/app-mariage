import { lazy, Suspense, useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Search } from 'lucide-react';
import { t } from '@/i18n';
import { AddSheet } from '@/shell/quick-actions';
import { BottomBar } from '@/shell/bottom-bar';
import { GoShortcutsHint, useGoShortcuts } from '@/shell/go-shortcuts';
import { usePages } from '@/shell/use-pages';
import { ShellProvider, useShell } from '@/shell/shell-context';
import { SidePanel } from '@/shell/side-panel';
import { Sidebar } from '@/shell/sidebar';
import {
    useRecordWeddingVisit,
    useShellWeddings,
} from '@/shell/use-shell-weddings';
import { WeddingIdentityContent } from '@/shell/wedding-identity';
import { WeddingRail } from '@/shell/wedding-rail';
import { WeddingSwitcher } from '@/shell/wedding-switcher-popover';
import { shortcutWeddings, weddingNames } from '@/shell/weddings';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { router } from '@inertiajs/react';
import { home } from '@/routes/wedding';
import { index as weddingsIndex } from '@/routes/weddings';
import type { BreadcrumbItem } from '@/types';

/** La palette ⌘K n'est chargée qu'à sa première ouverture (poids de l'entrée) : voir `PaletteLoader`. */
const CommandPalette = lazy(() =>
    import('@/shell/command-palette').then((module) => ({
        default: module.CommandPalette,
    })),
);

/**
 * Coquille du back-office, direction Carnet (design.md §11) : barre latérale avec l'identité du mariage (ordinateur),
 * rail de mariages (3 ou plus), un seul bandeau d'en-tête, fiche en colonne à droite pilotée par l'URL, barre basse
 * (mobile). Le contenu de la page passe en `children`.
 */
export function ShellLayout({
    children,
    breadcrumbs = [],
}: {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}) {
    useRecordWeddingVisit();

    return (
        <ShellProvider>
            <div className="flex min-h-svh bg-background text-foreground">
                <a
                    href="#content"
                    className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-background focus:p-3"
                >
                    {t('common.skipToContent')}
                </a>
                <WeddingRail />
                <Sidebar />
                <div className="flex min-w-0 flex-1 flex-col">
                    <HeaderBand breadcrumbs={breadcrumbs} />
                    <div className="flex min-h-0 flex-1">
                        <main
                            id="content"
                            className="min-w-0 flex-1 overflow-x-clip pb-20 md:pb-0"
                        >
                            {children}
                        </main>
                        <SidePanel />
                    </div>
                </div>
                <BottomBar />
                <PaletteLoader />
                <GoShortcuts />
            </div>
        </ShellProvider>
    );
}

/**
 * Un seul bandeau. Mobile : l'identité (ou le nom de l'application hors mariage), « Rechercher » et « Ajouter ».
 * Ordinateur : le fil d'Ariane de la page, et rien si la page n'en déclare pas.
 */
function HeaderBand({ breadcrumbs }: { breadcrumbs: BreadcrumbItem[] }) {
    const { weddings, current, multi, onLauncher, today } = useShellWeddings();
    const { openPalette } = useShell();
    const { isCurrentUrl } = useCurrentUrl();
    // Le fil d'Ariane est celui de la coquille : « Organisation / Mes mariages » ou « Léa & Marc / Accueil » ; les pages
    // hors mariage (réglages) déclarent le leur. « Voir le site » viendra avec la page du site (aucune cible aujourd'hui).
    const pages = usePages(current?.slug ?? null, weddings.length);
    const entry =
        current === null
            ? undefined
            : pages.find((item) => isCurrentUrl(item.href));
    const crumbs: BreadcrumbItem[] = onLauncher
        ? [
              { title: t('shell.crumb.organisation'), href: weddingsIndex() },
              { title: t('shell.nav.weddings'), href: weddingsIndex() },
          ]
        : current !== null && entry !== undefined
          ? [
                { title: weddingNames(current), href: home(current.slug) },
                { title: t(`shell.nav.${entry.key}`), href: entry.href },
            ]
          : breadcrumbs;

    return (
        <>
            <header className="flex h-14 shrink-0 items-center gap-1 border-b border-border px-3 md:hidden">
                <div className="flex min-w-0 flex-1 items-center">
                    {current === null ? (
                        onLauncher && (
                            <p
                                aria-hidden="true"
                                className="px-2 font-display text-lg font-bold"
                            >
                                {t('shell.launcher.title')}
                            </p>
                        )
                    ) : multi ? (
                        <WeddingSwitcher variant="mobile" wedding={current} />
                    ) : (
                        <div className="flex min-w-0 items-center gap-3 px-1">
                            <WeddingIdentityContent
                                wedding={current}
                                today={today}
                                compact
                            />
                        </div>
                    )}
                </div>
                <button
                    type="button"
                    onClick={() => openPalette()}
                    aria-label={t('shell.search.open')}
                    className="inline-flex size-11 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                >
                    <Search className="size-5" aria-hidden="true" />
                </button>
                <AddSheet />
            </header>
            {crumbs.length > 0 && (
                <header className="hidden h-14 shrink-0 items-center border-b border-border px-4 md:flex">
                    <Breadcrumbs breadcrumbs={crumbs} />
                </header>
            )}
        </>
    );
}

/** Raccourcis `G` puis… : pages, « Mes mariages », mariages 1 à 9 ; l'aide s'affiche entre les deux touches. */
function GoShortcuts() {
    const { weddings, current, multi, today } = useShellWeddings();
    const nav = usePages(current?.slug ?? null, weddings.length);
    const shortcuts = useMemo(
        () => shortcutWeddings(weddings, today),
        [weddings, today],
    );
    const handlers: Record<string, () => void> = {};

    for (const item of nav) {
        handlers[item.shortcut] = () => router.visit(item.href);
    }

    if (multi) {
        handlers.m = () => router.visit(weddingsIndex());
        shortcuts.forEach((wedding, index) => {
            handlers[String(index + 1)] = () =>
                router.visit(home(wedding.slug));
        });
    }

    const armed = useGoShortcuts(handlers);
    const keys = [
        ...nav.map(
            (item) =>
                `${item.shortcut.toUpperCase()} ${t(`shell.nav.${item.key}`).toLowerCase()}`,
        ),
        ...(multi
            ? [
                  t('shell.shortcuts.weddings'),
                  t('shell.shortcuts.wedding', { count: shortcuts.length }),
              ]
            : []),
    ];

    return <GoShortcutsHint visible={armed} keys={keys} />;
}

/**
 * Monte la palette à sa première ouverture, puis la garde montée (Radix anime la fermeture). Le morceau est aussi
 * préchargé au repos du navigateur, pour que le premier ⌘K ne l'attende pas.
 */
function PaletteLoader() {
    const { paletteOpen } = useShell();
    const [wanted, setWanted] = useState(false);

    if (paletteOpen && !wanted) {
        setWanted(true);
    }

    useEffect(() => {
        const preload = () => {
            void import('@/shell/command-palette');
            void import('@/shell/wedding-picker');
        };

        if ('requestIdleCallback' in window) {
            const handle = window.requestIdleCallback(preload);

            return () => window.cancelIdleCallback(handle);
        }

        const handle = setTimeout(preload, 2000);

        return () => clearTimeout(handle);
    }, []);

    return wanted ? (
        <Suspense fallback={null}>
            <CommandPalette />
        </Suspense>
    ) : null;
}
