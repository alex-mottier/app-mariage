// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { BottomBar } from './bottom-bar';
import { ShellProvider } from './shell-context';
import { Sidebar } from './sidebar';
import { lea, mount, setPage, unmount } from './test-support';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);

afterEach(unmount);

const can = (...granted: string[]) => ({
    can: {
        permissions: Object.fromEntries(
            [
                'guests.view',
                'guests.edit',
                'budget.view',
                'events.manage',
                'team.manage',
            ].map((permission) => [permission, granted.includes(permission)]),
        ),
    },
});

const links = (container: ParentNode) =>
    [...container.querySelectorAll('a')].map((a) => a.getAttribute('href'));

describe('menu entries and permissions (m36)', () => {
    it('shows Invités in the sidebar and the bottom bar with guests.view', () => {
        setPage('/w/lea-marc', [lea], can('guests.view'));
        mount(
            <ShellProvider>
                <Sidebar />
                <BottomBar />
            </ShellProvider>,
        );

        expect(links(document.querySelector('aside')!)).toContain(
            '/w/lea-marc/guests',
        );
        expect(
            links(document.querySelector('nav[aria-label]:not(aside nav)')!),
        ).toContain('/w/lea-marc/guests');
    });

    it.each([
        ['without any permission', can()],
        ['with other permissions only', can('guests.edit', 'budget.view')],
        ['without the shared can prop', {}],
    ])('hides Invités %s (hidden, never greyed out)', (_label, extra) => {
        setPage('/w/lea-marc', [lea], extra);
        mount(
            <ShellProvider>
                <Sidebar />
                <BottomBar />
            </ShellProvider>,
        );

        expect(document.body.innerHTML).not.toContain('/guests');
        expect(document.body.textContent).not.toContain('Invités');
        expect(links(document.querySelector('aside')!)).toContain(
            '/w/lea-marc',
        );
    });

    it('shows Événements with events.manage, in the sidebar and the bottom bar', () => {
        setPage('/w/lea-marc', [lea], can('events.manage'));
        mount(
            <ShellProvider>
                <Sidebar />
                <BottomBar />
            </ShellProvider>,
        );

        expect(links(document.querySelector('aside')!)).toContain(
            '/w/lea-marc/events',
        );
        expect(
            links(document.querySelector('nav[aria-label]:not(aside nav)')!),
        ).toContain('/w/lea-marc/events');
    });

    it.each([
        ['without any permission', can()],
        ['with other permissions only', can('guests.view', 'budget.view')],
        ['without the shared can prop', {}],
    ])('hides Événements %s (hidden, never greyed out)', (_label, extra) => {
        setPage('/w/lea-marc', [lea], extra);
        mount(
            <ShellProvider>
                <Sidebar />
                <BottomBar />
            </ShellProvider>,
        );

        expect(document.body.innerHTML).not.toContain('/events');
        expect(document.body.textContent).not.toContain('Événements');
    });
});

describe('team entry and team.manage (m36)', () => {
    it('shows Équipe in the sidebar with team.manage', () => {
        setPage('/w/lea-marc', [lea], can('team.manage'));
        mount(
            <ShellProvider>
                <Sidebar />
            </ShellProvider>,
        );

        expect(links(document.querySelector('aside')!)).toContain(
            '/w/lea-marc/team',
        );
    });

    it.each([
        ['without any permission', can()],
        ['with other permissions only', can('guests.view', 'events.manage')],
        ['without the shared can prop', {}],
    ])('hides Équipe %s (hidden, never greyed out)', (_label, extra) => {
        setPage('/w/lea-marc', [lea], extra);
        mount(
            <ShellProvider>
                <Sidebar />
                <BottomBar />
            </ShellProvider>,
        );

        expect(document.body.innerHTML).not.toContain('/team');
        expect(document.body.textContent).not.toContain('Équipe');
    });
});
