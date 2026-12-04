import { usePage } from '@inertiajs/react';
import { ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';

/** Compact : l'avatar seul (rail de monogrammes), le nom et l'e-mail restent dans le menu. */
export function UserMenu({
    side,
    compact = false,
}: {
    side: 'top' | 'bottom' | 'right';
    compact?: boolean;
}) {
    const { auth } = usePage().props;

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={t('shell.user.menu')}
                className={cn(
                    'flex items-center gap-2 rounded-md text-left hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-sidebar focus-visible:outline-none [&_.text-muted-foreground]:text-sidebar-foreground/70',
                    compact
                        ? 'size-10 justify-center [&>div]:hidden'
                        : 'w-full p-2',
                )}
                data-test="sidebar-menu-button"
            >
                <UserInfo user={auth.user} />
                {!compact && (
                    <ChevronsUpDown
                        className="ml-auto size-4"
                        aria-hidden="true"
                    />
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent
                className="min-w-56 rounded-lg"
                align={compact ? 'start' : 'end'}
                side={side}
            >
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
