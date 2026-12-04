import { ChevronsUpDown } from 'lucide-react';
import { cn } from '@/lib/utils';
import { weddingMeta } from '@/shell/wedding-labels';
import { WeddingMonogram } from '@/shell/wedding-monogram';
import { weddingNames, type ShellWedding } from '@/shell/weddings';

/**
 * Carte d'identité du mariage (concept A, design.md §11.2) : monogramme à la teinte du mariage, prénoms, date et J−x.
 * Contenu seulement : elle devient un simple bloc (un seul mariage) ou le bouton du sélecteur (plusieurs).
 */
export function WeddingIdentityContent({
    wedding,
    today,
    compact = false,
    chevron = false,
    tone = 'page',
}: {
    wedding: ShellWedding;
    today: Date;
    compact?: boolean;
    chevron?: boolean;
    /** `sidebar` : posé sur la barre latérale (texte secondaire en `sidebar-foreground/70`, jamais `muted-foreground`). */
    tone?: 'page' | 'sidebar';
}) {
    const secondary =
        tone === 'sidebar'
            ? 'text-sidebar-foreground/70'
            : 'text-muted-foreground';

    return (
        <>
            <WeddingMonogram wedding={wedding} size={compact ? 'sm' : 'md'} />
            <span className="flex min-w-0 flex-1 flex-col text-left">
                <span
                    className={cn(
                        'truncate font-display leading-tight font-bold tracking-tight',
                        compact ? 'text-base' : 'text-[1.0625rem]',
                    )}
                >
                    {weddingNames(wedding)}
                </span>
                <span
                    className={cn('truncate text-xs tabular-nums', secondary)}
                >
                    {weddingMeta(wedding, today)}
                </span>
            </span>
            {chevron && (
                <ChevronsUpDown
                    className={cn('size-4 shrink-0', secondary)}
                    aria-hidden="true"
                />
            )}
        </>
    );
}
