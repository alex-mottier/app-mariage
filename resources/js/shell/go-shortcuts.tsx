import { useEffect, useRef, useState } from 'react';
import { t } from '@/i18n';

/** Délai pour la touche qui suit `G` (design.md §11.2). */
export const SEQUENCE_TIMEOUT_MS = 1500;

/** Vrai si la touche serait tapée dans un champ : les raccourcis sans modificateur n'y valent pas. */
export function isEditableTarget(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return (
        target.isContentEditable ||
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) ||
        target.closest('[role="textbox"], [role="combobox"]') !== null
    );
}

function dialogIsOpen(): boolean {
    return (
        document.querySelector('[role="dialog"][data-state="open"]') !== null
    );
}

/**
 * Séquences `G` puis une touche, hors champ de saisie et hors dialogue ouvert, sans modificateur (⌘ et Ctrl sont aux
 * onglets du navigateur). `handlers` associe la 2e touche (minuscule) à l'action ; échéance de 1,5 s, Échap ou une
 * touche inconnue annulent. Un seul écouteur, retiré au démontage. Rend `armed` pour afficher l'aide.
 */
export function useGoShortcuts(
    handlers: Readonly<Record<string, () => void>>,
): boolean {
    const [armed, setArmed] = useState(false);
    const latest = useRef(handlers);
    const armedRef = useRef(false);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        latest.current = handlers;
    });

    useEffect(() => {
        const disarm = () => {
            armedRef.current = false;
            setArmed(false);

            if (timer.current !== null) {
                clearTimeout(timer.current);
                timer.current = null;
            }
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (
                event.defaultPrevented ||
                event.metaKey ||
                event.ctrlKey ||
                event.altKey ||
                event.isComposing
            ) {
                return;
            }

            if (isEditableTarget(event.target) || dialogIsOpen()) {
                disarm();

                return;
            }

            const key = event.key.toLowerCase();

            if (!armedRef.current) {
                if (key === 'g') {
                    armedRef.current = true;
                    setArmed(true);
                    timer.current = setTimeout(disarm, SEQUENCE_TIMEOUT_MS);
                }

                return;
            }

            disarm();

            const handler = Object.hasOwn(latest.current, key)
                ? latest.current[key]
                : undefined;

            if (handler !== undefined) {
                event.preventDefault();
                handler();
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('keydown', onKeyDown);
            disarm();
        };
    }, []);

    return armed;
}

/** Aide affichée entre `G` et la touche suivante. */
export function GoShortcutsHint({
    visible,
    keys,
}: {
    visible: boolean;
    keys: readonly string[];
}) {
    if (!visible) {
        return null;
    }

    return (
        <div
            role="status"
            className="fixed bottom-20 left-1/2 z-40 flex max-w-[calc(100%-2rem)] -translate-x-1/2 flex-wrap items-center justify-center gap-x-3 gap-y-1 rounded-float border border-border bg-popover px-4 py-2 text-sm text-popover-foreground shadow-float md:bottom-6"
        >
            <span className="font-semibold">{t('shell.shortcuts.armed')}</span>
            {keys.map((key) => (
                <span key={key} className="text-muted-foreground">
                    {key}
                </span>
            ))}
        </div>
    );
}
