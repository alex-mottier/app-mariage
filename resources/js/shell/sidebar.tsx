import { Link } from '@inertiajs/react';
import { LayoutGrid, Search } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as weddingsIndex } from '@/routes/weddings';
import { pagesFor } from '@/shell/nav';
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
    const { weddings, current, multi, today } = useShellWeddings();
    const { openPalette } = useShell();
    const { isCurrentUrl } = useCurrentUrl();
    const launcherActive = isCurrentUrl(weddingsIndex());
    const entries = pagesFor(current?.slug ?? null, weddings.length);

    return (
        <aside className="hidden w-64 shrink-0 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground md:sticky md:top-0 md:flex md:h-svh">
            <div className="p-3 pb-2">
                {current === null ? (
                    <Link
                        href={multi ? weddingsIndex() : dashboard()}
                        className="flex min-h-11 items-center gap-2 rounded-md p-2"
                    >
                        <AppLogo />
                    </Link>
                ) : multi ? (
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
            <button
                type="button"
                onClick={() => openPalette()}
                aria-label={t('shell.search.open')}
                className="mx-3 mb-2 flex h-10 items-center gap-2 rounded-md border border-sidebar-foreground/50 bg-transparent px-3 text-sm text-sidebar-foreground/70 transition-colors duration-[120ms] hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-sidebar focus-visible:outline-none"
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
                {multi && (
                    <Link
                        href={weddingsIndex()}
                        prefetch
                        aria-current={launcherActive ? 'page' : undefined}
                        className={cn(
                            'flex min-h-11 items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors duration-[120ms] focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-sidebar focus-visible:outline-none',
                            launcherActive
                                ? 'bg-sidebar-accent text-sidebar-accent-foreground [&_svg]:text-sidebar-primary'
                                : 'text-sidebar-foreground/70 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                        )}
                    >
                        <LayoutGrid className="size-5" aria-hidden="true" />
                        {t('shell.nav.weddings')}
                    </Link>
                )}
            </nav>
            <div className="border-t border-sidebar-border p-3">
                <UserMenu side="top" />
            </div>
        </aside>
    );
}
