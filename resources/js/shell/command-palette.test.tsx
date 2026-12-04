// @vitest-environment happy-dom
import { act } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { t } from '@/i18n';
import { CommandPalette } from './command-palette';
import { ShellProvider } from './shell-context';
import {
    byRole,
    camille,
    lea,
    mount,
    pageState,
    press,
    setPage,
    sofia,
    type,
    unmount,
    visit,
} from './test-support';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);

/** Le bouton qui retire le filtre `@` : trouvé par son nom accessible, qui vient du dictionnaire. */
function removeScopeButton() {
    return (
        [...document.querySelectorAll('button')].find(
            (button) =>
                button.getAttribute('aria-label') ===
                t('shell.search.scopeRemove'),
        ) ?? null
    );
}

function open() {
    press(window, 'k', { ctrlKey: true });

    return () => document.querySelector<HTMLInputElement>('[role="combobox"]')!;
}

function setup(weddings = [sofia, camille, lea], url = '/w/lea-marc') {
    setPage(url, weddings);
    mount(
        <ShellProvider>
            <button type="button" id="opener">
                {'ouvrir'}
            </button>
            <CommandPalette />
        </ShellProvider>,
    );
}

beforeEach(() => {
    visit.mockClear();
    sessionStorage.clear();
});
afterEach(unmount);

describe('CommandPalette (keyboard)', () => {
    it('opens with Ctrl+K and closes with the same shortcut', () => {
        setup();

        expect(byRole('dialog')).toHaveLength(0);

        open();

        expect(byRole('dialog')).toHaveLength(1);

        press(window, 'k', { metaKey: true });

        expect(byRole('dialog')).toHaveLength(0);
    });

    it('is a modal dialog with a labelled combobox, focused on open', () => {
        setup();
        const input = open()();

        expect(byRole('dialog')[0].getAttribute('aria-modal') ?? 'true').toBe(
            'true',
        );
        expect(input.getAttribute('aria-label')).toBe('Rechercher ou aller à');
        expect(document.activeElement).toBe(input);
        expect(input.getAttribute('aria-controls')).toBe(
            byRole('listbox')[0].id,
        );
    });

    it('lists the existing pages and the weddings, never a disabled entry', () => {
        setup();
        open();

        const labels = byRole('option').map((option) => option.textContent);

        expect(labels[0]).toContain('Accueil');
        expect(labels.some((label) => label?.includes('Mes mariages'))).toBe(
            true,
        );
        expect(
            byRole('option').every(
                (o) => o.getAttribute('aria-disabled') === null,
            ),
        ).toBe(true);
    });

    it('goes to the active item with the arrows and Enter', () => {
        setup();
        const input = open()();

        press(input, 'ArrowDown');
        press(input, 'Enter');

        expect(visit).toHaveBeenCalledTimes(1);
        expect(String(visit.mock.calls[0][0])).toContain('/weddings');
        expect(byRole('dialog')).toHaveLength(0);
    });

    it('filters on weddings with @, "back to the previous" first, and ⌫ on an empty field removes the filter', () => {
        setup();
        act(() => {
            sessionStorage.setItem(
                'shell.weddings',
                JSON.stringify({
                    current: 'lea-marc',
                    previous: 'sofia-nathan',
                }),
            );
        });
        const input = open()();

        type(input, '@');

        const scope = byRole('dialog')[0].textContent ?? '';
        const options = byRole('option');

        expect(scope).toContain('Mariages');
        expect(options[0].textContent).toContain('Revenir à Sofia & Nathan');
        expect(
            options.every((option) => !option.textContent?.includes('Accueil')),
        ).toBe(true);
        expect(input.value).toBe('');

        press(input, 'ArrowDown');
        press(input, 'Enter');

        expect(String(visit.mock.calls[0][0])).toContain('/w/sofia-nathan');
    });

    it('lets the scope be removed with its button and with Backspace', () => {
        setup();
        const input = open()();

        type(input, '@');
        const remove = removeScopeButton()!;

        expect(remove).not.toBeNull();

        act(() => remove.click());

        expect(removeScopeButton()).toBeNull();

        type(input, '@');
        press(input, 'Backspace');

        expect(removeScopeButton()).toBeNull();
    });

    it('does not treat @ as a filter for an account with a single wedding', () => {
        setup([lea]);
        const input = open()();

        type(input, '@');

        expect(removeScopeButton()).toBeNull();
        expect(byRole('option')).toHaveLength(0);
        expect(byRole('status')[0].textContent).toContain('Rien ne correspond');
    });

    it('returns the focus to where it came from on Escape', async () => {
        setup();
        const opener = document.getElementById('opener')!;
        opener.focus();
        open();

        expect(document.activeElement).not.toBe(opener);

        press(document.activeElement ?? document.body, 'Escape');
        // Radix rend le focus dans un `setTimeout(0)` après le démontage.
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 10));
        });

        expect(byRole('dialog')).toHaveLength(0);
        expect(document.activeElement).toBe(opener);
    });

    it('starts again from a clean state at each opening', () => {
        setup();
        const input = open()();
        type(input, '@sof');
        press(window, 'k', { ctrlKey: true });
        open();

        expect(
            document.querySelector<HTMLInputElement>('[role="combobox"]')!
                .value,
        ).toBe('');
        expect(removeScopeButton()).toBeNull();
        expect(pageState.url).toBe('/w/lea-marc');
    });
});
