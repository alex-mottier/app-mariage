import { t } from '@/i18n';
import { MoreSheet } from '@/shell/more-sheet';
import { usePages } from '@/shell/use-pages';
import { NavEntry } from '@/shell/nav-entry';
import { useShellWeddings } from '@/shell/use-shell-weddings';

/** Barre basse mobile : les entrées principales dont la page existe, puis « Plus » (feuille du bas). */
export function BottomBar() {
    const { weddings, current, multi } = useShellWeddings();
    const entries = usePages(current?.slug ?? null, weddings.length);

    return (
        <nav
            aria-label={t('shell.mobileNav.label')}
            className="fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            {entries
                .filter((item) => item.primary)
                .map((item) => (
                    <NavEntry key={item.key} item={item} layout="tab" />
                ))}
            <MoreSheet
                entries={entries.filter((item) => !item.primary)}
                multi={multi}
            />
        </nav>
    );
}
