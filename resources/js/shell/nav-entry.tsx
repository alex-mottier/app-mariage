import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { t } from '@/i18n';
import type { ShellNavItem } from '@/shell/nav';

type Props = {
    item: ShellNavItem;
    layout: 'row' | 'tab';
};

/** Une entrée du menu : lien si la route existe, sinon élément désactivé (jamais un lien mort). */
export function NavEntry({ item, layout }: Props) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const Icon = item.icon;
    const label = t(`shell.nav.${item.key}`);
    const active = item.href !== null && isCurrentOrParentUrl(item.href);
    const classes = cn(
        'flex items-center text-sm font-medium transition-colors duration-[120ms]',
        layout === 'row'
            ? 'gap-3 rounded-md px-3 py-2 hover:bg-sidebar-accent/60'
            : 'min-h-14 flex-1 flex-col justify-center gap-1 py-2 text-xs',
        active
            ? layout === 'row'
                ? 'bg-sidebar-accent text-sidebar-accent-foreground [&_svg]:text-sidebar-primary'
                : 'text-primary'
            : 'text-muted-foreground hover:text-foreground',
    );

    if (item.href === null) {
        return (
            <span
                role="link"
                aria-disabled="true"
                title={t('shell.nav.soon')}
                className={cn(classes, 'cursor-not-allowed opacity-50')}
            >
                <Icon className="size-5" aria-hidden="true" />
                {label}
            </span>
        );
    }

    return (
        <Link
            href={item.href}
            prefetch
            aria-current={active ? 'page' : undefined}
            className={classes}
        >
            <Icon className="size-5" aria-hidden="true" />
            {label}
        </Link>
    );
}
