import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { ReactNode } from 'react';

export type PaletteScope = 'weddings' | null;

type ShellState = {
    paletteOpen: boolean;
    paletteScope: PaletteScope;
    openPalette: (scope?: PaletteScope) => void;
    setPaletteOpen: (open: boolean) => void;
    /** Rend le focus à l'élément d'où la palette a été ouverte (Échap : « Échap rend le focus »). */
    restorePaletteFocus: () => void;
};

const ShellContext = createContext<ShellState | null>(null);

/** ⌘K ou Ctrl+K : `metaKey` ou `ctrlKey` avec la touche K, sans Maj ni Alt. */
export function isPaletteShortcut(event: KeyboardEvent): boolean {
    return (
        (event.metaKey || event.ctrlKey) &&
        !event.altKey &&
        !event.shiftKey &&
        event.key.toLowerCase() === 'k'
    );
}

/**
 * État de la coquille partagé par la barre latérale, l'en-tête mobile et la palette : ouverte ou non, et filtre `@`.
 * Un seul écouteur global pour ⌘K / Ctrl+K, retiré au démontage (aucun état serveur, mode worker).
 */
export function ShellProvider({ children }: { children: ReactNode }) {
    const [paletteOpen, setPaletteOpen] = useState(false);
    const [paletteScope, setPaletteScope] = useState<PaletteScope>(null);
    const origin = useRef<Element | null>(null);
    const openPalette = useCallback((scope: PaletteScope = null) => {
        origin.current = document.activeElement;
        setPaletteScope(scope);
        setPaletteOpen(true);
    }, []);
    const restorePaletteFocus = useCallback(() => {
        const target = origin.current;

        origin.current = null;

        if (target instanceof HTMLElement && target.isConnected) {
            target.focus();
        }
    }, []);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (isPaletteShortcut(event)) {
                event.preventDefault();
                setPaletteScope(null);
                setPaletteOpen((open) => {
                    if (!open) {
                        origin.current = document.activeElement;
                    }

                    return !open;
                });
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const value = useMemo(
        () => ({
            paletteOpen,
            paletteScope,
            openPalette,
            setPaletteOpen,
            restorePaletteFocus,
        }),
        [paletteOpen, paletteScope, openPalette, restorePaletteFocus],
    );

    return <ShellContext value={value}>{children}</ShellContext>;
}

export function useShell(): ShellState {
    const value = useContext(ShellContext);

    if (value === null) {
        throw new Error('useShell must be used inside <ShellProvider>.');
    }

    return value;
}
