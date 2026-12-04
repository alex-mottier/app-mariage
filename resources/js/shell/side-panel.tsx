import { Link, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { t } from '@/i18n';
import { parsePanel, withPanel } from '@/shell/panel';
import { panels } from '@/shell/panels';

/**
 * Zone panneau à droite, ouverte et fermée par l'URL (`?panel=`). Desktop : colonne ; mobile : plein écran. Échap
 * ou le bouton referment le panneau (navigation Inertia sans perdre le défilement, historique remplacé).
 */
export function SidePanel() {
    const { url } = usePage();
    const search = url.includes('?') ? url.slice(url.indexOf('?')) : '';
    const panel = parsePanel(search);
    const closeRef = useRef<HTMLAnchorElement>(null);
    const closeUrl = withPanel(url, null);
    const type = panel?.type ?? null;

    useEffect(() => {
        if (type === null) {
            return;
        }

        closeRef.current?.focus();

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                closeRef.current?.click();
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [type]);

    if (panel === null) {
        return null;
    }

    const Content = Object.hasOwn(panels, panel.type)
        ? panels[panel.type]
        : null;

    return (
        <aside
            aria-label={t('shell.panel.label')}
            className="fixed inset-0 z-40 flex flex-col overflow-y-auto bg-background md:static md:inset-auto md:z-auto md:w-96 md:shrink-0 md:border-l md:border-border"
            data-test="side-panel"
        >
            <div className="flex justify-end p-2">
                <Link
                    ref={closeRef}
                    href={closeUrl}
                    preserveScroll
                    preserveState
                    replace
                    aria-label={t('shell.panel.close')}
                    className="rounded-md p-2 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                >
                    <X className="size-5" aria-hidden="true" />
                </Link>
            </div>
            <div className="flex-1 p-4 pt-0">
                {Content === null ? (
                    <p className="text-sm text-muted-foreground">
                        {t('shell.panel.unknown')}
                    </p>
                ) : (
                    <Content id={panel.id} />
                )}
            </div>
        </aside>
    );
}
