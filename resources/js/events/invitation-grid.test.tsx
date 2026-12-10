// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { InvitationGrid, peopleLabel } from './invitation-grid';
import { click, lea, mount, setPage, unmount } from '@/shell/test-support';

const router = vi.hoisted(() => ({ put: vi.fn(), delete: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return { ...support.inertiaMock, router };
});

afterEach(async () => {
    vi.clearAllMocks();
    await unmount();
});

const event = (id: string, name: string) => ({
    id,
    name,
    venue: null,
    address: null,
    startsAt: null,
    endsAt: null,
    rsvpEnabled: true,
    mapUrl: null,
});

const grid: App.Domains.Guests.Public.Data.EventInvitationGridData = {
    events: [event('e1', 'Cérémonie'), event('e2', 'Repas')],
    groups: [
        { id: 'g1', name: 'Famille', peopleCount: 12 },
        { id: 'g2', name: 'Amis', peopleCount: 0 },
    ],
    invited: { g1: ['e2'] },
};

function open(value = grid) {
    setPage('/w/lea-marc/events', [lea], {});
    mount(<InvitationGrid grid={value} />);
}

const cell = (name: string) =>
    document.querySelector<HTMLElement>(`[aria-label="${name}"]`)!;

describe('InvitationGrid', () => {
    it('shows one row per group, one column per event, and who is invited', () => {
        open();

        expect(document.querySelectorAll('thead th')).toHaveLength(3);
        expect(document.querySelectorAll('tbody tr')).toHaveLength(2);
        expect(
            cell('Famille est invité à Repas').getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            cell('Famille est invité à Cérémonie').getAttribute('aria-checked'),
        ).toBe('false');
        expect(document.body.textContent).toContain('12 personnes');
        expect(document.body.textContent).toContain('Aucune personne');
    });

    it('invites with PUT and removes with DELETE, keeping the page state', () => {
        open();
        click(cell('Famille est invité à Cérémonie'));
        click(cell('Famille est invité à Repas'));

        expect(router.put.mock.calls[0][0]).toBe(
            '/w/lea-marc/events/e1/groups/g1',
        );
        expect(router.put.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
        });
        expect(router.delete.mock.calls[0][0]).toBe(
            '/w/lea-marc/events/e2/groups/g1',
        );
    });

    it('says so when there is no group yet', () => {
        open({ ...grid, groups: [], invited: {} });

        expect(document.querySelector('table')).toBeNull();
        expect(document.body.textContent).toContain('Aucun groupe');
    });

    it('counts people in French', () => {
        expect(peopleLabel(1)).toBe('1 personne');
        expect(peopleLabel(3)).toBe('3 personnes');
    });
});
