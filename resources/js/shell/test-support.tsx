import { act } from 'react';
import type { ReactElement } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { vi } from 'vite-plus/test';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { ShellWedding } from '@/shell/weddings';

/*
 * Aides des tests de composants de la coquille (tâche 18d). Joués dans un DOM simulé (happy-dom) : ils prouvent la logique
 * et l'accessibilité au clavier (rôles, focus, touches), PAS le rendu visuel d'un navigateur. Inertia est simulé : la page
 * courante est `pageState`, les navigations sont enregistrées dans `visit`.
 */

(
    globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }
).IS_REACT_ACT_ENVIRONMENT = true;

globalThis.ResizeObserver ??= class {
    observe() {}
    unobserve() {}
    disconnect() {}
};

export const visit = vi.fn();

export const pageState: {
    url: string;
    props: Record<string, unknown>;
} = { url: '/dashboard', props: {} };

type LinkProps = {
    href: string | { url: string };
    children?: React.ReactNode;
    [key: string]: unknown;
};

/** À utiliser dans `vi.mock('@inertiajs/react', () => import('./test-support').then((m) => m.inertiaMock))`. */
export const inertiaMock = {
    usePage: () => pageState,
    router: { visit, flushAll: vi.fn(), on: vi.fn(() => () => undefined) },
    Head: () => null,
    Link: ({
        href,
        children,
        prefetch: _prefetch,
        preserveScroll: _preserveScroll,
        preserveState: _preserveState,
        replace: _replace,
        as: _as,
        ...rest
    }: LinkProps) => (
        <a href={typeof href === 'string' ? href : href.url} {...rest}>
            {children}
        </a>
    ),
};

export const lea: ShellWedding = {
    slug: 'lea-marc',
    partnerOne: 'Léa',
    partnerTwo: 'Marc',
    date: '2027-06-13',
    pinRank: null,
    recentRank: null,
    venue: null,
};
export const sofia: ShellWedding = {
    slug: 'sofia-nathan',
    partnerOne: 'Sofia',
    partnerTwo: 'Nathan',
    date: '2027-04-24',
    pinRank: null,
    recentRank: null,
    venue: null,
};
export const camille: ShellWedding = {
    slug: 'camille-jonas',
    partnerOne: 'Camille',
    partnerTwo: 'Jonas',
    date: '2027-05-08',
    pinRank: null,
    recentRank: null,
    venue: null,
};
export const sarah: ShellWedding = {
    slug: 'sarah-david',
    partnerOne: 'Sarah',
    partnerTwo: 'David',
    date: '2020-09-12',
    pinRank: null,
    recentRank: null,
    venue: null,
};

export function setPage(
    url: string,
    weddings: ShellWedding[],
    extra: Record<string, unknown> = {},
) {
    pageState.url = url;
    pageState.props = {
        name: 'App mariage',
        auth: {
            user: {
                name: 'Léa Morel',
                email: 'lea@example.test',
                emailVerified: true,
            },
        },
        weddings,
        errors: {},
        ...extra,
    };
}

let root: Root | null = null;
let container: HTMLDivElement | null = null;

export function mount(element: ReactElement) {
    container = document.createElement('div');
    document.body.append(container);
    root = createRoot(container);

    const render = (node: ReactElement) =>
        act(() => {
            root?.render(<TooltipProvider>{node}</TooltipProvider>);
        });

    render(element);

    return { container, rerender: render };
}

export function unmountNow() {
    act(() => root?.unmount());
    container?.remove();
    root = null;
    container = null;
    // Radix pose des attributs sur `body` (verrou de défilement, événements de pointeur) : on repart d'un `body` neuf.
    document.body.innerHTML = '';
    document.body.removeAttribute('style');
    document.body.removeAttribute('data-scroll-locked');
}

/** Démonte, puis laisse passer les `setTimeout(0)` de Radix (retour du focus) pour qu'ils ne tombent pas dans le test suivant. */
export async function unmount() {
    unmountNow();
    await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 5));
    });
}

export function press(
    target: EventTarget,
    key: string,
    init: KeyboardEventInit = {},
) {
    act(() => {
        target.dispatchEvent(
            new KeyboardEvent('keydown', {
                key,
                bubbles: true,
                cancelable: true,
                ...init,
            }),
        );
    });
}

/** Saisie dans un champ contrôlé par React (le setter natif déclenche `onChange`). */
export function type(input: HTMLInputElement, value: string) {
    act(() => {
        const setter = Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )?.set;
        setter?.call(input, value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

export function click(element: Element) {
    act(() => {
        (element as HTMLElement).click();
    });
}

export function byRole(role: string, name?: string | RegExp): HTMLElement[] {
    return Array.from(
        document.querySelectorAll<HTMLElement>(`[role="${role}"]`),
    ).filter((el) => {
        if (name === undefined) {
            return true;
        }

        const label = el.getAttribute('aria-label') ?? el.textContent ?? '';

        return typeof name === 'string'
            ? label.includes(name)
            : name.test(label);
    });
}

/** Attend qu'une assertion passe (chargements paresseux, `import()` dynamique), au plus `timeout` ms. */
export async function waitFor(assertion: () => void, timeout = 2000) {
    const start = Date.now();

    for (;;) {
        try {
            assertion();

            return;
        } catch (error) {
            if (Date.now() - start > timeout) {
                throw error;
            }

            await act(async () => {
                await new Promise((resolve) => setTimeout(resolve, 10));
            });
        }
    }
}
