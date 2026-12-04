import { Link, usePage } from '@inertiajs/react';
import { Ellipsis, LayoutGrid, LogOut, Settings } from 'lucide-react';
import { useState } from 'react';
import { UserInfo } from '@/components/user-info';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { t } from '@/i18n';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { index as weddingsIndex } from '@/routes/weddings';
import type { ShellNavItem } from '@/shell/nav';
import { NavEntry } from '@/shell/nav-entry';

const row =
    'flex min-h-12 w-full items-center gap-3 rounded-md px-3 py-3 text-left text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

/**
 * « Plus » de la barre basse mobile : feuille du bas (lignes de 48 px) avec les pages secondaires, « Mes mariages » pour
 * un compte à plusieurs mariages, puis le compte. Remplace le menu déroulant ancré en bas à droite (design.md §11.1).
 */
export function MoreSheet({
    entries,
    multi,
}: {
    entries: readonly ShellNavItem[];
    multi: boolean;
}) {
    const { auth } = usePage().props;
    const cleanup = useMobileNavigation();
    const [open, setOpen] = useState(false);
    const close = () => setOpen(false);

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger className="flex min-h-14 flex-1 flex-col items-center justify-center gap-1 py-2 text-xs font-medium text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                <Ellipsis className="size-5" aria-hidden="true" />
                {t('shell.nav.more')}
            </SheetTrigger>
            <SheetContent side="bottom" className="max-h-[85svh] gap-0 p-0">
                <SheetHeader className="p-4 pr-14">
                    <SheetTitle>{t('shell.more.title')}</SheetTitle>
                    <SheetDescription className="sr-only">
                        {t('shell.more.description')}
                    </SheetDescription>
                </SheetHeader>
                <div className="flex flex-col overflow-y-auto px-2 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    {entries.map((item) => (
                        <NavEntry
                            key={item.key}
                            item={item}
                            layout="sheet"
                            onNavigate={close}
                        />
                    ))}
                    {multi && (
                        <Link
                            href={weddingsIndex()}
                            onClick={close}
                            className={row}
                        >
                            <LayoutGrid className="size-5" aria-hidden="true" />
                            {t('shell.nav.weddings')}
                        </Link>
                    )}
                    {auth.user && (
                        <div className="mt-2 flex flex-col border-t border-border pt-2">
                            <div className="flex items-center gap-2 px-3 py-2">
                                <UserInfo user={auth.user} showEmail />
                            </div>
                            <Link
                                href={edit()}
                                prefetch
                                onClick={() => {
                                    cleanup();
                                    close();
                                }}
                                className={row}
                            >
                                <Settings
                                    className="size-5"
                                    aria-hidden="true"
                                />
                                {t('shell.user.settings')}
                            </Link>
                            <Link
                                href={logout()}
                                as="button"
                                onClick={() => {
                                    cleanup();
                                    close();
                                }}
                                className={row}
                                data-test="logout-button"
                            >
                                <LogOut className="size-5" aria-hidden="true" />
                                {t('shell.user.logout')}
                            </Link>
                        </div>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
