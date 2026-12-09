import { Link, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { Suspense, useEffect, useId, useRef } from 'react';
import { t } from '@/i18n';
import { parsePanel, withPanel } from '@/shell/panel';
import { panels } from '@/shell/panels';

const FIELD_SELECTOR =
    'input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="combobox"], [role="textbox"]';

/** Le focus est dans un champ de saisie : Échap y appartient (effacer, fermer une liste), il ne ferme pas le panneau. */
function isEditingField(target: EventTarget | null): boolean {
    return target instanceof Element && target.closest(FIELD_SELECTOR) !== null;
}

/**
 * Fiche en colonne à droite (400 px), ouverte et fermée par l'URL (`?panel=`) : en-tête avec titre, pied d'actions de la
 * fiche, glissement de 200 ms (un fondu seul en mouvement réduit) ; sur mobile, feuille du bas (85 % de la hauteur au plus, voile, contenu qui défile). À l'ouverture, le focus va
 * au titre ; Échap (hors d'un champ de saisie et d'un dialogue ouvert, dont la palette ⌘K) ou le bouton referment (navigation Inertia sans perdre le défilement, historique remplacé) et le
 * focus revient à l'élément d'où l'on venait, la ligne d'origine.
 */
export function SidePanel() {
    const { url, props } = usePage();
    const search = url.includes('?') ? url.slice(url.indexOf('?')) : '';
    const panel = parsePanel(search);
    const titleId = useId();
    const titleRef = useRef<HTMLHeadingElement>(null);
    const closeRef = useRef<HTMLAnchorElement>(null);
    const closeUrl = withPanel(url, null);
    const type = panel?.type ?? null;

    useEffect(() => {
        if (type === null) {
            return;
        }

        const origin = document.activeElement;
        const title = titleRef.current;

        title?.focus();

        const onKeyDown = (event: KeyboardEvent) => {
            const dialogOpen =
                document.querySelector('[role="dialog"][data-state="open"]') !==
                null;

            if (
                event.key === 'Escape' &&
                !dialogOpen &&
                !isEditingField(event.target) &&
                !event.defaultPrevented
            ) {
                closeRef.current?.click();
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('keydown', onKeyDown);

            const active = document.activeElement;
            const focusIsLost =
                active === null || active === document.body || active === title;

            if (
                focusIsLost &&
                origin instanceof HTMLElement &&
                origin.isConnected
            ) {
                origin.focus();
            }
        };
    }, [type]);

    if (panel === null) {
        return null;
    }

    const definition = Object.hasOwn(panels, panel.type)
        ? panels[panel.type]
        : null;
    const Content = definition?.component ?? null;
    const Footer = definition?.footer ?? null;
    const title =
        definition === null
            ? t('shell.panel.unknownTitle')
            : definition.title(panel.id, props);

    return (
        <>
            {/* Mobile : voile derrière la feuille du bas ; toucher le voile referme (aucun focus clavier : Échap et le bouton suffisent). */}
            <Link
                href={closeUrl}
                preserveScroll
                preserveState
                replace
                tabIndex={-1}
                aria-hidden="true"
                data-test="side-panel-scrim"
                className="fixed inset-0 z-40 animate-in bg-foreground/40 duration-200 fade-in-0 md:hidden"
            />
            <aside
                aria-labelledby={titleId}
                className="fixed inset-x-0 bottom-0 z-50 flex max-h-[85svh] animate-in flex-col overflow-hidden rounded-t-[var(--radius-float)] border-t border-border bg-background shadow-float duration-200 slide-in-from-bottom-8 motion-reduce:slide-in-from-bottom-0 md:static md:inset-auto md:z-auto md:max-h-none md:w-[25rem] md:shrink-0 md:rounded-none md:border-t-0 md:border-l md:shadow-none md:slide-in-from-right-8"
                data-test="side-panel"
            >
                <div
                    aria-hidden="true"
                    className="mx-auto mt-2 h-1 w-9 shrink-0 rounded-full bg-border md:hidden"
                />
                <header className="flex h-14 shrink-0 items-center gap-2 border-b border-border pr-2 pl-4">
                    <h2
                        id={titleId}
                        ref={titleRef}
                        tabIndex={-1}
                        className="min-w-0 flex-1 truncate font-display text-base font-semibold outline-none"
                    >
                        {title}
                    </h2>
                    <Link
                        ref={closeRef}
                        href={closeUrl}
                        preserveScroll
                        preserveState
                        replace
                        aria-label={t('shell.panel.close')}
                        className="inline-flex size-11 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        <X className="size-5" aria-hidden="true" />
                    </Link>
                </header>
                <div className="min-h-0 flex-1 overflow-y-auto p-4">
                    {Content === null ? (
                        <p className="text-sm text-muted-foreground">
                            {t('shell.panel.unknown')}
                        </p>
                    ) : (
                        <Suspense fallback={null}>
                            <Content id={panel.id} />
                        </Suspense>
                    )}
                </div>
                {Footer !== null && (
                    <footer className="flex shrink-0 items-center justify-end gap-2 border-t border-border p-3">
                        <Suspense fallback={null}>
                            <Footer id={panel.id} />
                        </Suspense>
                    </footer>
                )}
            </aside>
        </>
    );
}
