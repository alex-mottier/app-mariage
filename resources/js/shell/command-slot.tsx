import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/i18n';

const SHORTCUT = '⌘K';

/**
 * Emplacement ⌘K (ux.md : recherche invités et fournisseurs en phase 1, copilote en phase 3). Cette tâche livre le
 * déclencheur, le raccourci (⌘K ou Ctrl+K) et la boîte de dialogue vide ; le contenu arrive avec la recherche
 * (domaine Search).
 */
export function CommandSlot() {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (
                (event.metaKey || event.ctrlKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setOpen((current) => !current);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label={t('shell.search.open')}
                className="flex h-9 w-full max-w-md items-center gap-2 rounded-md border border-input px-3 text-sm text-muted-foreground hover:bg-accent"
            >
                <Search className="size-4" aria-hidden="true" />
                <span className="flex-1 text-left">
                    {t('shell.search.placeholder')}
                </span>
                <kbd className="hidden rounded border border-border px-1.5 text-xs md:inline">
                    {SHORTCUT}
                </kbd>
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('shell.search.title')}</DialogTitle>
                        <DialogDescription>
                            {t('shell.search.description')}
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        {t('shell.search.empty')}
                    </p>
                </DialogContent>
            </Dialog>
        </>
    );
}
