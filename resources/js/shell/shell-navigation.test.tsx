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
import { BottomBar } from './bottom-bar';
import { CommandPalette } from './command-palette';
import { ShellProvider } from './shell-context';
import { Sidebar } from './sidebar';
import { WeddingRail } from './wedding-rail';
import { WeddingSwitcher } from './wedding-switcher-popover';
import { AddSheet } from './quick-actions';
import {
    byRole,
    camille,
    click,
    lea,
    mount,
    press,
    setPage,
    sofia,
    sarah,
    unmount,
    visit,
    waitFor,
} from './test-support';
import { Plus } from 'lucide-react';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);

const settle = () =>
    act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 10));
    });

beforeEach(() => {
    // Les J-x dépendent de la date du jour : on la fige (seule `Date` est simulée, les minuteries restent réelles).
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2026, 11, 4, 12));
    visit.mockClear();
    sessionStorage.clear();
});
afterEach(async () => {
    await unmount();
    vi.useRealTimers();
});

describe('Sidebar identity', () => {
    it('shows the identity of a single wedding with no switcher at all', () => {
        setPage('/w/lea-marc', [lea]);
        mount(
            <ShellProvider>
                <Sidebar />
            </ShellProvider>,
        );

        const aside = document.querySelector('aside')!;

        expect(aside.textContent).toContain('Léa & Marc');
        expect(aside.textContent).toContain('13 juin 2027');
        expect(aside.querySelector('[aria-haspopup="dialog"]')).toBeNull();
        expect(aside.textContent).not.toContain('Mes mariages');
    });

    it('turns the identity into the switcher button for several weddings, named in full', () => {
        setPage('/w/lea-marc', [sofia, camille, lea]);
        mount(
            <ShellProvider>
                <Sidebar />
            </ShellProvider>,
        );

        const trigger = document.querySelector<HTMLElement>(
            '[data-test="wedding-switcher"]',
        )!;

        expect(trigger.getAttribute('aria-haspopup')).toBe('dialog');
        expect(trigger.getAttribute('aria-label')).toBe(
            'Léa & Marc, 13 juin 2027. Changer de mariage',
        );
        // « Mes mariages » est le bouton grille du rail, pas une entrée de la barre latérale (maquette B).
        expect(document.querySelector('aside')!.textContent).not.toContain(
            'Mes mariages',
        );
    });

    it('lists only pages that exist: no greyed-out entry', () => {
        setPage('/w/lea-marc', [lea]);
        mount(
            <ShellProvider>
                <Sidebar />
            </ShellProvider>,
        );

        const nav = document.querySelector('nav')!;

        expect(nav.querySelectorAll('a')).toHaveLength(1);
        expect(nav.querySelector('[aria-disabled]')).toBeNull();
        expect(nav.querySelector('a')!.getAttribute('aria-current')).toBe(
            'page',
        );
    });

    it('opens the palette from the visible search button', async () => {
        setPage('/w/lea-marc', [lea]);
        mount(
            <ShellProvider>
                <Sidebar />
                <CommandPalette />
            </ShellProvider>,
        );

        const search = [...document.querySelectorAll('button')].find((b) =>
            b.textContent?.includes('Rechercher'),
        )!;

        expect(search.textContent).toContain('⌘K');
        expect(search.getAttribute('aria-label')).toBe('Rechercher ou aller à');

        click(search);
        await settle();

        expect(byRole('dialog')).toHaveLength(1);
    });
});

describe('Sidebar on « Mes mariages » and outside a wedding', () => {
    it('is absent on the launcher of a multi-wedding account (the rail replaces it)', () => {
        setPage('/weddings', [sofia, camille, lea]);
        mount(
            <ShellProvider>
                <Sidebar />
            </ShellProvider>,
        );

        expect(document.querySelector('aside')).toBeNull();
    });

    it('has no logo and no application name outside a wedding', () => {
        setPage('/settings/profile', [sofia, camille, lea]);
        mount(
            <ShellProvider>
                <Sidebar />
            </ShellProvider>,
        );

        const aside = document.querySelector('aside')!;

        expect(aside.querySelector('svg path[d^="M17.2"]')).toBeNull();
        expect(aside.textContent).not.toContain('App mariage');
    });
});

describe('WeddingSwitcher (popover)', () => {
    function setup() {
        setPage('/w/lea-marc', [sofia, camille, lea, sarah]);
        mount(<WeddingSwitcher variant="sidebar" wedding={lea} />);

        return document.querySelector<HTMLElement>(
            '[data-test="wedding-switcher"]',
        )!;
    }

    it('opens a dialog with the search focused, and lists the account weddings only', async () => {
        const trigger = setup();

        click(trigger);
        await waitFor(() => expect(byRole('option')).toHaveLength(4));

        expect(byRole('dialog')).toHaveLength(1);
        expect(document.activeElement?.getAttribute('role')).toBe('combobox');
    });

    it('picks a wedding with the keyboard: opens its home and closes', async () => {
        const trigger = setup();

        click(trigger);
        await waitFor(() => expect(byRole('option')).toHaveLength(4));
        press(document.activeElement!, 'Enter');
        await settle();

        expect(visit).toHaveBeenCalledTimes(1);
        expect(
            String(visit.mock.calls[0][0].url ?? visit.mock.calls[0][0]),
        ).toContain('/w/sofia-nathan');
        expect(byRole('dialog')).toHaveLength(0);
    });

    it('does not navigate when the current wedding is picked', async () => {
        const trigger = setup();

        click(trigger);
        await waitFor(() => expect(byRole('option')).toHaveLength(4));
        click(
            byRole('option').find((o) =>
                o.textContent?.includes('Léa & Marc'),
            )!,
        );
        await settle();

        expect(visit).not.toHaveBeenCalled();
    });

    it('closes on Escape and gives the focus back to the button', async () => {
        const trigger = setup();

        click(trigger);
        await waitFor(() => expect(byRole('option')).toHaveLength(4));
        press(document.activeElement!, 'Escape');
        await settle();

        expect(byRole('dialog')).toHaveLength(0);
        expect(document.activeElement).toBe(trigger);
    });
});

describe('WeddingSwitcher (bottom sheet, mobile)', () => {
    it('opens a bottom sheet titled "Vos mariages" with the same search', async () => {
        setPage('/w/lea-marc', [sofia, camille, lea]);
        mount(<WeddingSwitcher variant="mobile" wedding={lea} />);

        click(document.querySelector('[data-test="wedding-switcher-mobile"]')!);
        await waitFor(() =>
            expect(
                byRole('dialog')[0].querySelector('[role="combobox"]'),
            ).not.toBeNull(),
        );

        const dialog = byRole('dialog')[0];

        expect(dialog.textContent).toContain('Vos mariages');
        expect(dialog.textContent).toContain('Tous les mariages');
    });
});

describe('WeddingRail', () => {
    it('is hidden for a single wedding and shown from two', () => {
        setPage('/w/lea-marc', [lea]);
        mount(<WeddingRail />);
        expect(document.querySelector('nav')).toBeNull();

        setPage('/w/lea-marc', [sofia, lea]);
        mount(<WeddingRail />);
        expect(document.querySelector('nav')).not.toBeNull();
    });

    it('carries the account menu only on « Mes mariages », where there is no sidebar', () => {
        setPage('/weddings', [sofia, camille, lea]);
        mount(<WeddingRail />);
        expect(
            document.querySelector('[data-test="sidebar-menu-button"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('nav a')?.getAttribute('aria-current'),
        ).toBe('page');
    });

    it('has no account menu inside a wedding (the sidebar has it)', () => {
        setPage('/w/lea-marc', [sofia, camille, lea]);
        mount(<WeddingRail />);
        expect(
            document.querySelector('[data-test="sidebar-menu-button"]'),
        ).toBeNull();
    });

    it('links the launcher and each wedding, with full accessible names, marking the open one', () => {
        setPage('/w/lea-marc', [sofia, camille, lea, sarah]);
        mount(<WeddingRail />);

        const links = [...document.querySelectorAll('nav a')];
        const labels = links.map((a) => a.getAttribute('aria-label'));

        expect(labels[0]).toBe('Mes mariages');
        expect(labels).toContain('Léa & Marc, J−191');
        expect(labels.some((label) => label?.includes('Sarah'))).toBe(false);
        expect(
            links
                .filter((a) => a.getAttribute('aria-current') === 'page')
                .map((a) => a.getAttribute('aria-label')),
        ).toEqual(['Léa & Marc, J−191']);
    });
});

describe('BottomBar and "Plus" sheet (mobile)', () => {
    it('has the existing primary pages and a Plus button, no disabled entry', () => {
        setPage('/w/lea-marc', [lea]);
        mount(<BottomBar />);

        const nav = document.querySelector('nav')!;

        expect(nav.querySelectorAll('a')).toHaveLength(1);
        expect(nav.querySelector('[aria-disabled]')).toBeNull();
        expect(nav.textContent).toContain('Plus');
    });

    it('opens a bottom sheet with "Mes mariages" (several weddings), settings and logout, rows of 48 px', async () => {
        setPage('/w/lea-marc', [sofia, lea]);
        mount(<BottomBar />);

        click(
            [...document.querySelectorAll('button')].find((b) =>
                b.textContent?.includes('Plus'),
            )!,
        );
        await settle();

        const dialog = byRole('dialog')[0];

        expect(dialog.textContent).toContain('Mes mariages');
        expect(dialog.textContent).toContain('Réglages');
        expect(dialog.textContent).toContain('Se déconnecter');
        expect(
            dialog.querySelectorAll('a.min-h-12, button.min-h-12').length,
        ).toBeGreaterThanOrEqual(3);
    });

    it('does not offer "Mes mariages" with a single wedding', async () => {
        setPage('/w/lea-marc', [lea]);
        mount(<BottomBar />);

        click(
            [...document.querySelectorAll('button')].find((b) =>
                b.textContent?.includes('Plus'),
            )!,
        );
        await settle();

        expect(byRole('dialog')[0].textContent).not.toContain('Mes mariages');
    });
});

describe('AddSheet', () => {
    it('is not shown while no module registers an action (hidden, not greyed out)', () => {
        setPage('/w/lea-marc', [lea]);
        mount(<AddSheet />);

        expect(document.querySelector('button')).toBeNull();
    });

    it('opens a bottom sheet listing the registered actions', async () => {
        setPage('/w/lea-marc', [lea]);
        mount(
            <AddSheet
                actions={[
                    {
                        key: 'guest',
                        label: 'Un invité',
                        icon: Plus,
                        href: '/w/lea-marc/guests/create',
                    },
                ]}
            />,
        );

        click(document.querySelector('button')!);
        await settle();

        const link = byRole('dialog')[0].querySelector('a')!;

        expect(link.textContent).toBe('Un invité');
        expect(link.getAttribute('href')).toBe('/w/lea-marc/guests/create');
    });
});
