import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

/** Lien dans le texte (design.md §5) : toujours souligné, prune, survol plus épais. */
export const textLinkClassName =
    'cursor-pointer text-primary underline decoration-1 underline-offset-4 transition-colors duration-[120ms] hover:decoration-2';

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link className={cn(textLinkClassName, className)} {...props}>
            {children}
        </Link>
    );
}
