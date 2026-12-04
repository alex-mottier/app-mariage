import { Ellipsis } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { t } from '@/i18n';
import { NavEntry } from '@/shell/nav-entry';
import { shellNav } from '@/shell/nav';
import { MoreMenuContent } from '@/shell/more-menu';

/** Barre basse mobile : 4 entrées principales et « Plus » (entrées secondaires, compte). */
export function BottomBar() {
    return (
        <nav
            aria-label={t('shell.mobileNav.label')}
            className="fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            {shellNav
                .filter((item) => item.primary)
                .map((item) => (
                    <NavEntry key={item.key} item={item} layout="tab" />
                ))}
            <DropdownMenu>
                <DropdownMenuTrigger className="flex flex-1 flex-col items-center gap-1 py-2 text-xs font-medium text-muted-foreground">
                    <Ellipsis className="size-5" aria-hidden="true" />
                    {t('shell.nav.more')}
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    side="top"
                    className="min-w-56"
                >
                    <MoreMenuContent />
                </DropdownMenuContent>
            </DropdownMenu>
        </nav>
    );
}
