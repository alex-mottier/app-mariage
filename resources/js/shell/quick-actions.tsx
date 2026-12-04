import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { t } from '@/i18n';

/**
 * Actions de « Ajouter » (feuille du bas sur mobile) : un invité, une tâche, une dépense… Chaque module qui livre
 * un formulaire d'ajout inscrit son action ici (libellé déjà traduit, adresse de la page). Vide tant qu'aucun module
 * n'en a : le bouton « Ajouter » n'est alors pas affiché (« caché, pas grisé »), jamais une feuille vide.
 */
export type QuickAction = {
    key: string;
    label: string;
    icon: LucideIcon;
    href: string;
};

export const quickActions: readonly QuickAction[] = [];

export function AddSheet({
    actions = quickActions,
}: {
    actions?: readonly QuickAction[];
}) {
    const [open, setOpen] = useState(false);

    if (actions.length === 0) {
        return null;
    }

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger
                aria-label={t('shell.add.open')}
                className="inline-flex size-11 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
            >
                <Plus className="size-5" aria-hidden="true" />
            </SheetTrigger>
            <SheetContent side="bottom" className="max-h-[85svh] gap-0 p-0">
                <SheetHeader className="p-4 pr-14">
                    <SheetTitle>{t('shell.add.title')}</SheetTitle>
                    <SheetDescription>
                        {t('shell.add.description')}
                    </SheetDescription>
                </SheetHeader>
                <ul className="grid grid-cols-2 gap-2 overflow-y-auto p-4 pt-0 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    {actions.map((action) => (
                        <li key={action.key}>
                            <Link
                                href={action.href}
                                onClick={() => setOpen(false)}
                                className="flex min-h-12 items-center gap-3 rounded-md border border-border px-3 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <action.icon
                                    className="size-5"
                                    aria-hidden="true"
                                />
                                {action.label}
                            </Link>
                        </li>
                    ))}
                </ul>
            </SheetContent>
        </Sheet>
    );
}
