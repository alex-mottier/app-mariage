import { usePage } from '@inertiajs/react';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { t } from '@/i18n';
import { shellNav } from '@/shell/nav';

/** Contenu du menu « Plus » : entrées secondaires (désactivées tant que sans route), puis le compte. */
export function MoreMenuContent() {
    const { auth } = usePage().props;

    return (
        <>
            {shellNav
                .filter((item) => !item.primary)
                .map((item) => (
                    <DropdownMenuItem key={item.key} disabled>
                        <item.icon aria-hidden="true" />
                        {t(`shell.nav.${item.key}`)}
                    </DropdownMenuItem>
                ))}
            {auth.user && (
                <>
                    <DropdownMenuSeparator />
                    <UserMenuContent user={auth.user} />
                </>
            )}
        </>
    );
}
