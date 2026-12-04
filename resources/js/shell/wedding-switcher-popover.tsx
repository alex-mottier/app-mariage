import { Link, router } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';
import { toast } from 'sonner';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { t } from '@/i18n';
import { cn } from '@/lib/utils';
import { index as weddingsIndex } from '@/routes/weddings';
import { home } from '@/routes/wedding';
import { switcherLabel } from '@/shell/wedding-labels';
import { WeddingIdentityContent } from '@/shell/wedding-identity';
import { useShellWeddings } from '@/shell/use-shell-weddings';
import { weddingNames, type ShellWedding } from '@/shell/weddings';

/** La liste n'est chargée qu'à la première ouverture du sélecteur (poids de l'entrée). */
const WeddingPicker = lazy(() =>
    import('@/shell/wedding-picker').then((module) => ({
        default: module.WeddingPicker,
    })),
);

const triggerClasses =
    'flex w-full items-center gap-3 rounded-md text-left transition-colors duration-[120ms] focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none';

/**
 * Sélecteur rapide d'un compte à plusieurs mariages : la carte d'identité ouvre un popover (ordinateur) ou une feuille
 * du bas (mobile) avec recherche. Choisir un mariage ouvre son Accueil et l'annonce dans un toast. Les deux variantes
 * sont montées côte à côte et masquées par CSS selon la largeur ; une seule s'ouvre.
 */
export function WeddingSwitcher({
    variant,
    wedding,
}: {
    variant: 'sidebar' | 'mobile';
    wedding: ShellWedding;
}) {
    const { weddings, currentSlug, today } = useShellWeddings();
    const [open, setOpen] = useState(false);
    const pick = (picked: ShellWedding) => {
        setOpen(false);

        if (picked.slug !== currentSlug) {
            router.visit(home(picked.slug));
            toast.message(
                t('shell.weddings.switched', { names: weddingNames(picked) }),
            );
        }
    };
    const picker = (
        <Suspense fallback={<div className="h-28" aria-hidden="true" />}>
            <WeddingPicker
                weddings={weddings}
                currentSlug={currentSlug}
                today={today}
                onPick={pick}
            />
        </Suspense>
    );

    if (variant === 'mobile') {
        return (
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetTrigger
                    aria-label={switcherLabel(wedding)}
                    className={cn(
                        triggerClasses,
                        'min-h-11 min-w-0 px-1 hover:bg-accent hover:text-accent-foreground',
                    )}
                    data-test="wedding-switcher-mobile"
                >
                    <WeddingIdentityContent
                        wedding={wedding}
                        today={today}
                        compact
                        chevron
                    />
                </SheetTrigger>
                <SheetContent side="bottom" className="max-h-[85svh] gap-0 p-0">
                    <SheetHeader className="p-4 pr-14">
                        <SheetTitle>{t('shell.weddings.listTitle')}</SheetTitle>
                        <SheetDescription className="sr-only">
                            {t('shell.weddings.label')}
                        </SheetDescription>
                    </SheetHeader>
                    {picker}
                    <Link
                        href={weddingsIndex()}
                        onClick={() => setOpen(false)}
                        className="flex min-h-12 items-center border-t border-border px-4 text-sm font-medium text-primary underline underline-offset-4"
                    >
                        {t('shell.weddings.all')}
                    </Link>
                </SheetContent>
            </Sheet>
        );
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger
                aria-label={switcherLabel(wedding)}
                className={cn(
                    triggerClasses,
                    'p-3 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-offset-sidebar',
                )}
                data-test="wedding-switcher"
            >
                <WeddingIdentityContent
                    wedding={wedding}
                    today={today}
                    chevron
                    tone="sidebar"
                />
            </PopoverTrigger>
            <PopoverContent
                className="w-[22rem]"
                aria-label={t('shell.weddings.label')}
            >
                {picker}
                <div className="flex items-center justify-between border-t border-border px-3 py-2 text-xs text-muted-foreground">
                    <Link
                        href={weddingsIndex()}
                        onClick={() => setOpen(false)}
                        className="text-sm font-medium text-primary underline underline-offset-4"
                    >
                        {t('shell.weddings.all')}
                    </Link>
                </div>
            </PopoverContent>
        </Popover>
    );
}
