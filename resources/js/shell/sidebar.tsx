import { Search } from 'lucide-react';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { usePages } from '@/shell/use-pages';
import { NavEntry } from '@/shell/nav-entry';
import { useShell } from '@/shell/shell-context';
import { UserMenu } from '@/shell/user-menu';
import { useShellWeddings } from '@/shell/use-shell-weddings';
import { WeddingIdentityContent } from '@/shell/wedding-identity';
import { WeddingSwitcher } from '@/shell/wedding-switcher-popover';

const SHORTCUT = '⌘K';

/**
 * Barre latérale Carnet (ordinateur seulement ; sur mobile : barre basse) : l'identité du mariage en tête (un seul
 * mariage : un bloc, sans sélecteur ; plusieurs : le bouton du sélecteur), la recherche visible, les pages, « Mes
 * mariages » pour un compte à plusieurs mariages, le compte en pied. Hors mariage, le nom de l'application remplace
 * l'identité.
 */
export function Sidebar() {
    const { weddings, current, multi, onLauncher, today } = useShellWeddings();
    const { openPalette } = useShell();
    const entries = usePages(current?.slug ?? null, weddings.length);

    // « Mes mariages » (plusieurs mariages) : le rail de monogrammes porte la navigation, pas de barre latérale (maquette B).
    if (onLauncher && multi) {
        return null;
    }

    return (
        <aside
            aria-label={t('shell.sidebar.label')}
            className="hidden w-64 shrink-0 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground md:sticky md:top-0 md:flex md:h-svh"
        >
            {current !== null && (
                <div className="p-3 pb-2">
                    {multi ? (
                        <WeddingSwitcher variant="sidebar" wedding={current} />
                    ) : (
                        <div className="flex items-center gap-3 p-3">
                            <WeddingIdentityContent
                                wedding={current}
                                today={today}
                                tone="sidebar"
                            />
                        </div>
                    )}
                </div>
            )}
            <button
                type="button"
                onClick={() => openPalette()}
                aria-label={t('shell.search.open')}
                className={cn(
                    'mx-3 mb-2 flex h-10 items-center gap-2 rounded-md border border-sidebar-foreground/50 bg-transparent px-3 text-sm text-sidebar-foreground/70 transition-colors duration-[120ms] hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-sidebar focus-visible:outline-none',
                    current === null && 'mt-3',
                )}
            >
                <Search className="size-4" aria-hidden="true" />
                <span className="flex-1 text-left">
                    {t('shell.search.button')}
                </span>
                <kbd className="rounded border border-sidebar-foreground/50 px-1.5 text-xs">
                    {SHORTCUT}
                </kbd>
            </button>
            <nav
                aria-label={t('shell.nav.label')}
                className="flex flex-1 flex-col gap-1 overflow-y-auto px-3 py-1"
            >
                {entries.map((item) => (
                    <NavEntry key={item.key} item={item} layout="row" />
                ))}
            </nav>
            <div className="border-t border-sidebar-border p-3">
                <UserMenu side="top" />
            </div>
        </aside>
    );
}
