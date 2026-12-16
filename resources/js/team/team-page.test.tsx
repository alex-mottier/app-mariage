// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import WeddingTeam from '@/pages/wedding/team';
import {
    byRole,
    click,
    lea,
    mount,
    setPage,
    unmount,
    waitFor,
} from '@/shell/test-support';

const router = vi.hoisted(() => ({ delete: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return { ...support.inertiaMock, router };
});

afterEach(async () => {
    vi.clearAllMocks();
    await unmount();
});

type Member = App.Domains.Access.Public.Data.TeamMemberData;

const member = (overrides: Partial<Member>): Member => ({
    membershipId: '0190aaaa-0000-7000-8000-000000000001',
    role: 'co_organizer',
    accountName: 'Chris Orga',
    accountEmail: 'chris@example.test',
    personName: null,
    removable: true,
    ...overrides,
});

function open(members: Member[], errors: Record<string, string> = {}) {
    setPage('/w/lea-marc/team', [lea], { team: { members }, errors });
}

const buttons = () => [...document.querySelectorAll('button')];

describe('team page', () => {
    it('lists each member with name, email and role', () => {
        open([
            member({
                membershipId: 'a',
                role: 'couple',
                accountName: 'Camille Mariée',
                accountEmail: 'camille@example.test',
                removable: false,
            }),
            member({ membershipId: 'b' }),
        ]);
        mount(<WeddingTeam />);

        const text = document.body.textContent ?? '';

        expect(text).toContain('Camille Mariée');
        expect(text).toContain('camille@example.test');
        expect(text).toContain('Mariés');
        expect(text).toContain('Chris Orga');
        expect(text).toContain('Co-organisateur');
    });

    it('shows a remove button only on removable rows, and explains the last couple', () => {
        open([
            member({ membershipId: 'a', role: 'couple', removable: false }),
            member({ membershipId: 'b' }),
            member({ membershipId: 'c', accountName: 'Zoé', removable: false }),
        ]);
        mount(<WeddingTeam />);

        expect(buttons().map((b) => b.getAttribute('aria-label'))).toEqual([
            'Retirer Chris Orga de l’équipe',
        ]);
        expect(document.body.textContent).toContain(
            'Dernier compte des mariés',
        );
    });

    it('does not say last couple when there are two couples', () => {
        open([
            member({ membershipId: 'a', role: 'couple', removable: false }),
            member({ membershipId: 'b', role: 'couple' }),
        ]);
        mount(<WeddingTeam />);

        expect(document.body.textContent).not.toContain(
            'Dernier compte des mariés',
        );
    });

    it('asks for confirmation, then deletes the membership', async () => {
        open([member({ membershipId: 'b' })]);
        mount(<WeddingTeam />);

        click(buttons().find((b) => b.textContent === 'Retirer')!);
        await waitFor(() => expect(byRole('dialog')).toHaveLength(1));

        expect(router.delete).not.toHaveBeenCalled();
        expect(byRole('dialog')[0].textContent).toContain(
            'Retirer Chris Orga de l’équipe ?',
        );

        click(buttons().find((b) => b.textContent === 'Retirer de l’équipe')!);

        expect(router.delete).toHaveBeenCalledWith(
            '/w/lea-marc/team/b',
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows the form error when the server refuses the last couple', () => {
        open([member({})], { membership: 'refused' });
        mount(<WeddingTeam />);

        expect(byRole('alert')[0].textContent).toContain(
            'Le dernier compte des mariés ne peut pas être retiré',
        );
    });
});
