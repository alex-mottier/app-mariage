import { cn } from '@/lib/utils';
import {
    weddingInitials,
    weddingTint,
    type ShellWedding,
} from '@/shell/weddings';

const sizes = {
    xs: 'size-[26px] rounded-sm text-[11px]',
    sm: 'size-8 rounded-md text-xs',
    md: 'size-10 rounded-md text-sm',
} as const;

/**
 * Monogramme d'un mariage : ses initiales sur la teinte du mariage (`wedding-tint-n`, design.md §11.5). Décoratif :
 * le nom du mariage est toujours écrit à côté ou dans le nom accessible du lien ; les initiales restent visibles, la
 * teinte ne porte jamais l'information seule.
 */
export function WeddingMonogram({
    wedding,
    size = 'md',
    className,
}: {
    wedding: ShellWedding;
    size?: keyof typeof sizes;
    className?: string;
}) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'wedding-monogram inline-flex shrink-0 items-center justify-center font-display font-bold tracking-tight whitespace-nowrap',
                `wedding-tint-${weddingTint(wedding.slug)}`,
                sizes[size],
                className,
            )}
        >
            {weddingInitials(wedding)}
        </span>
    );
}
