import { Link } from '@inertiajs/react';
import { LayoutGrid } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { home } from '@/routes/wedding';
import { index as weddingsIndex } from '@/routes/weddings';
import { UserMenu } from '@/shell/user-menu';
import { useShellWeddings } from '@/shell/use-shell-weddings';
import { countdownLabel, weddingMeta } from '@/shell/wedding-labels';
import { WeddingMonogram } from '@/shell/wedding-monogram';
import { shortcutWeddings, weddingNames } from '@/shell/weddings';

/** Seuil sous lequel le rail est inutile et masqué : un compte à plusieurs mariages a le rail (précision d'Alex, 2026-12-04). */
export const RAIL_MIN_WEDDINGS = 2;

/**
 * Rail de monogrammes à gauche (ordinateur, plusieurs mariages) : le lanceur puis les mariages à un clic, dans
 * l'ordre de `G` puis 1 à 9 (`shortcutWeddings`). Chaque lien a son nom complet ; l'infobulle (survol et focus) double
 * l'étiquette, elle n'en est jamais la seule source.
 */
export function WeddingRail() {
    const { weddings, currentSlug, onLauncher, today } = useShellWeddings();

    if (weddings.length < RAIL_MIN_WEDDINGS) {
        return null;
    }

    const shortcuts = shortcutWeddings(weddings, today);
    const ring =
        'rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-sidebar focus-visible:outline-none';

    return (
        <nav
            aria-label={t('shell.weddings.rail')}
            className="hidden w-[68px] shrink-0 flex-col items-center gap-2 border-r border-sidebar-border bg-sidebar py-3 md:sticky md:top-0 md:flex md:h-svh"
        >
            <Tooltip>
                <TooltipTrigger asChild>
                    <Link
                        href={weddingsIndex()}
                        aria-label={t('shell.nav.weddings')}
                        aria-current={onLauncher ? 'page' : undefined}
                        className={cn(
                            ring,
                            'flex size-10 items-center justify-center hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                            onLauncher
                                ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                                : 'text-sidebar-foreground/70',
                        )}
                    >
                        <LayoutGrid className="size-5" aria-hidden="true" />
                    </Link>
                </TooltipTrigger>
                <TooltipContent side="right">
                    {t('shell.weddings.railAll')}
                </TooltipContent>
            </Tooltip>
            <span className="h-px w-8 bg-sidebar-border" aria-hidden="true" />
            {shortcuts.map((wedding, index) => {
                const current = wedding.slug === currentSlug;

                return (
                    <Tooltip key={wedding.slug}>
                        <TooltipTrigger asChild>
                            <Link
                                href={home(wedding.slug)}
                                prefetch
                                aria-label={t('shell.weddings.railItem', {
                                    names: weddingNames(wedding),
                                    when:
                                        countdownLabel(wedding, today) ??
                                        weddingMeta(wedding, today),
                                })}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    ring,
                                    'flex size-10 items-center justify-center',
                                    current &&
                                        'ring-2 ring-primary ring-offset-2 ring-offset-sidebar',
                                )}
                            >
                                <WeddingMonogram wedding={wedding} size="sm" />
                            </Link>
                        </TooltipTrigger>
                        <TooltipContent side="right">
                            {t('shell.weddings.railTip', {
                                names: weddingNames(wedding),
                                position: index + 1,
                            })}
                        </TooltipContent>
                    </Tooltip>
                );
            })}
            {onLauncher && (
                <div className="mt-auto">
                    <UserMenu side="right" compact />
                </div>
            )}
        </nav>
    );
}
