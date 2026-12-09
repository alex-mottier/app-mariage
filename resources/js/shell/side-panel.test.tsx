// @vitest-environment happy-dom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { SidePanel } from './side-panel';
import { lea, mount, press, setPage, unmount } from './test-support';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);
vi.mock('@/shell/panels', () => ({
    panels: {
        foyer: {
            title: (id: string | null) => `Foyer ${id}`,
            component: ({ id }: { id: string | null }) => (
                <p>{`Contenu du foyer ${id}`}</p>
            ),
            footer: () => <button type="button">{'Relancer'}</button>,
        },
    },
}));

afterEach(unmount);

describe('SidePanel', () => {
    it('renders nothing without a ?panel= parameter', () => {
        setPage('/w/lea-marc', [lea]);
        const { container } = mount(<SidePanel />);

        expect(container.querySelector('aside')).toBeNull();
    });

    it('opens a panel named by its title, with its content and its footer, focus on the title', () => {
        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        mount(<SidePanel />);

        const aside = document.querySelector('aside')!;
        const title = aside.querySelector('h2')!;

        expect(aside.getAttribute('aria-labelledby')).toBe(title.id);
        expect(title.textContent).toBe('Foyer rochat');
        expect(aside.textContent).toContain('Contenu du foyer rochat');
        expect(aside.querySelector('footer')?.textContent).toBe('Relancer');
        expect(document.activeElement).toBe(title);
    });

    it('closes through a link that drops only the panel from the address', () => {
        setPage('/w/lea-marc/guests?page=2&panel=foyer:rochat', [lea]);
        mount(<SidePanel />);

        const close = document.querySelector('aside a')!;

        expect(close.getAttribute('aria-label')).toBe(
            'Fermer le panneau (Échap)',
        );
        expect(close.getAttribute('href')).toBe('/w/lea-marc/guests?page=2');
    });

    it('closes on Escape (clicks the close link)', () => {
        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        mount(<SidePanel />);
        const close = document.querySelector<HTMLAnchorElement>('aside a')!;
        const clicked = vi.fn((event: Event) => event.preventDefault());
        close.addEventListener('click', clicked);

        press(document.activeElement!, 'Escape');

        expect(clicked).toHaveBeenCalledTimes(1);
    });

    it('gives the focus back to where it came from once closed', () => {
        setPage('/w/lea-marc', [lea]);
        const opener = document.createElement('button');
        document.body.append(opener);
        opener.focus();
        const { rerender } = mount(<SidePanel />);

        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        rerender(<SidePanel />);
        expect(document.activeElement).not.toBe(opener);

        setPage('/w/lea-marc', [lea]);
        rerender(<SidePanel />);
        act(() => undefined);

        expect(document.activeElement).toBe(opener);
        opener.remove();
    });

    it('says so for a panel type that is not registered, never a broken page', () => {
        setPage('/w/lea-marc?panel=inconnu', [lea]);
        mount(<SidePanel />);

        expect(document.querySelector('aside')!.textContent).toContain(
            'Ce panneau n’existe pas.',
        );
        expect(document.querySelector('aside h2')!.textContent).toBe(
            'Panneau introuvable',
        );
    });

    it('does not close while a dialog is open (Escape belongs to the dialog)', () => {
        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        mount(<SidePanel />);
        const close = document.querySelector<HTMLAnchorElement>('aside a')!;
        const clicked = vi.fn((event: Event) => event.preventDefault());
        close.addEventListener('click', clicked);
        const dialog = document.createElement('div');
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('data-state', 'open');
        document.body.append(dialog);

        press(document.body, 'Escape');
        dialog.remove();

        expect(clicked).not.toHaveBeenCalled();
    });

    it('does not close on Escape typed in a field of the panel (Escape belongs to the field)', () => {
        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        mount(<SidePanel />);
        const close = document.querySelector<HTMLAnchorElement>('aside a')!;
        const clicked = vi.fn((event: Event) => event.preventDefault());
        close.addEventListener('click', clicked);

        for (const tag of ['input', 'textarea', 'select']) {
            const field = document.createElement(tag);
            document.body.append(field);
            field.focus();

            press(field, 'Escape');
            field.remove();
        }

        const editable = document.createElement('div');
        editable.setAttribute('contenteditable', 'true');
        document.body.append(editable);
        press(editable, 'Escape');
        editable.remove();

        expect(clicked).not.toHaveBeenCalled();
    });

    it('does not close while the command palette is open (a dialog with the search field)', () => {
        setPage('/w/lea-marc?panel=foyer:rochat', [lea]);
        mount(<SidePanel />);
        const close = document.querySelector<HTMLAnchorElement>('aside a')!;
        const clicked = vi.fn((event: Event) => event.preventDefault());
        close.addEventListener('click', clicked);
        const dialog = document.createElement('div');
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('data-state', 'open');
        const search = document.createElement('input');
        dialog.append(search);
        document.body.append(dialog);
        search.focus();

        press(search, 'Escape');
        press(document.body, 'Escape');
        dialog.remove();

        expect(clicked).not.toHaveBeenCalled();
    });
});
