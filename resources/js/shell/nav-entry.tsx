import { Link } from '@inertiajs/react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { t } from '@/i18n';
import type { ShellNavItem } from '@/shell/nav';

type Props = {
    item: ShellNavItem;
    layout: 'row' | 'tab' | 'sheet';
    onNavigate?: () => void;
};

/**
 * Une entrée du menu. Il n'y a jamais d'entrée désactivée : une page sans route n'est pas dans `shellNavFor`
 * (« caché, pas grisé »). L'accueil d'un mariage (`/w/{slug}`) est actif seulement sur sa page exacte : ses
 * sous-pages auront leurs propres entrées.
 */
export function NavEntry({ item, layout, onNavigate }: Props) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const Icon = item.icon;
    const label = t(`shell.nav.${item.key}`);
    const active =
        item.key === 'home'
            ? isCurrentUrl(item.href)
            : isCurrentOrParentUrl(item.href);
    const classes = cn(
        'flex items-center text-sm font-medium transition-colors duration-[120ms] focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none',
        layout === 'row' &&
            'min-h-11 gap-3 rounded-md px-3 py-2 hover:bg-sidebar-accent',
        layout === 'tab' &&
            'min-h-14 flex-1 flex-col justify-center gap-1 py-2 text-xs',
        layout === 'sheet' &&
            'min-h-12 gap-3 rounded-md px-3 py-3 hover:bg-accent',
        active
            ? layout === 'row'
                ? 'bg-sidebar-accent text-sidebar-accent-foreground [&_svg]:text-sidebar-primary'
                : 'text-primary'
            : layout === 'row'
              ? 'text-sidebar-foreground/70 hover:text-sidebar-accent-foreground'
              : 'text-muted-foreground hover:text-foreground',
    );

    return (
        <Link
            href={item.href}
            prefetch
            aria-current={active ? 'page' : undefined}
            className={classes}
            onClick={onNavigate}
        >
            <Icon className="size-5" aria-hidden="true" />
            {label}
        </Link>
    );
}
