import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { t } from '@/i18n';
import { NavEntry } from '@/shell/nav-entry';
import { shellNav } from '@/shell/nav';
import { UserMenu } from '@/shell/user-menu';
import { dashboard } from '@/routes';

/** Barre latérale (desktop seulement : sur mobile, c'est la barre basse). */
export function Sidebar() {
    return (
        <aside className="hidden w-60 shrink-0 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground md:flex">
            <Link
                href={dashboard()}
                prefetch
                className="flex items-center gap-2 p-4"
            >
                <AppLogo />
            </Link>
            <nav
                aria-label={t('shell.nav.label')}
                className="flex flex-1 flex-col gap-1 px-3"
            >
                {shellNav.map((item) => (
                    <NavEntry key={item.key} item={item} layout="row" />
                ))}
            </nav>
            <div className="border-t border-sidebar-border p-3">
                <UserMenu side="top" />
            </div>
        </aside>
    );
}
