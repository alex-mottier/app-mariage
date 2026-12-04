import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';
import type { ReactNode } from 'react';

export type PaletteScope = 'weddings' | null;

type ShellState = {
    paletteOpen: boolean;
    paletteScope: PaletteScope;
    openPalette: (scope?: PaletteScope) => void;
    setPaletteOpen: (open: boolean) => void;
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
    const openPalette = useCallback((scope: PaletteScope = null) => {
        setPaletteScope(scope);
        setPaletteOpen(true);
    }, []);

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (isPaletteShortcut(event)) {
                event.preventDefault();
                setPaletteScope(null);
                setPaletteOpen((open) => !open);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const value = useMemo(
        () => ({ paletteOpen, paletteScope, openPalette, setPaletteOpen }),
        [paletteOpen, paletteScope, openPalette],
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
