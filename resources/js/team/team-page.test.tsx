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

const router = vi.hoisted(() => ({ delete: vi.fn(), reload: vi.fn() }));
const http = vi.hoisted(() => ({
    post: vi.fn(),
    setData: vi.fn(),
    data: { budget: false },
    processing: false,
}));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return { ...support.inertiaMock, router, useHttp: () => http };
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

type Links = App.Domains.Access.Public.Data.PendingAccessLinksData;

const noLinks: Links = { links: [], total: 0 };

function open(
    members: Member[],
    errors: Record<string, string> = {},
    invitations: Links = noLinks,
) {
    setPage('/w/lea-marc/team', [lea], {
        team: { members },
        invitations,
        errors,
    });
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

        expect(
            buttons()
                .map((b) => b.getAttribute('aria-label'))
                .filter((label) => label !== null),
        ).toEqual(['Retirer Chris Orga de l’équipe']);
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
        open([member({})], {
            membership:
                'Le dernier compte des mariés ne peut pas être retiré de l’équipe.',
        });
        mount(<WeddingTeam />);

        expect(byRole('alert')[0].textContent).toContain(
            'Le dernier compte des mariés ne peut pas être retiré',
        );
    });

    it('shows the server message when the removal is refused for rights', () => {
        open([member({})], {
            membership:
                'Retrait refusé : vos droits ne permettent pas de retirer ce membre.',
        });
        mount(<WeddingTeam />);

        expect(byRole('alert')[0].textContent).toContain('Retrait refusé');
        expect(byRole('alert')[0].textContent).not.toContain('dernier compte');
    });

    describe('invitations', () => {
        it('posts the invitation and shows the link once, then refreshes the pending list', async () => {
            http.post.mockResolvedValue({
                url: 'https://app.test/acces/secret-token',
                expiresAt: '2027-01-08T10:00:00Z',
            });
            open([member({})]);
            mount(<WeddingTeam />);
            click(
                document.querySelector<HTMLElement>(
                    '[data-test=team-invite-create]',
                )!,
            );

            await waitFor(() =>
                expect(
                    document.querySelector('[data-test=team-invite-url]'),
                ).not.toBeNull(),
            );

            expect(http.post).toHaveBeenCalledWith(
                '/w/lea-marc/team/invitations',
            );
            expect(
                document.querySelector<HTMLInputElement>(
                    '[data-test=team-invite-url]',
                )!.value,
            ).toBe('https://app.test/acces/secret-token');
            expect(document.body.textContent).toContain('ne sera plus affiché');
            expect(router.reload).toHaveBeenCalledWith({
                only: ['invitations'],
            });
        });

        it('says so without a link when the server refuses', async () => {
            http.post.mockRejectedValue(new Error('403'));
            open([member({})]);
            mount(<WeddingTeam />);
            click(
                document.querySelector<HTMLElement>(
                    '[data-test=team-invite-create]',
                )!,
            );

            await waitFor(() =>
                expect(
                    document.querySelector('[data-test=team-invite-failed]'),
                ).not.toBeNull(),
            );

            expect(
                document.querySelector('[data-test=team-invite-url]'),
            ).toBeNull();
        });

        it('lists pending and expired links with their state, and says when the list is cut', () => {
            open(
                [member({})],
                {},
                {
                    total: 12,
                    links: [
                        {
                            id: 'a',
                            preset: 'co_organizer',
                            state: 'pending',
                            createdAt: '2027-01-01T10:00:00Z',
                            expiresAt: '2027-01-08T10:00:00Z',
                        },
                        {
                            id: 'b',
                            preset: 'co_organizer_budget',
                            state: 'expired',
                            createdAt: '2026-12-01T10:00:00Z',
                            expiresAt: '2026-12-08T10:00:00Z',
                        },
                    ],
                },
            );
            mount(<WeddingTeam />);

            const text = document.body.textContent ?? '';

            expect(
                document.querySelectorAll('[data-test=team-pending-links] li'),
            ).toHaveLength(2);
            expect(text).toContain('En attente');
            expect(text).toContain('Expiré');
            expect(text).toContain('Co-organisateur (budget compris)');
            expect(text).toContain('10 autres liens');
        });

        it('says there is no pending link', () => {
            open([member({})]);
            mount(<WeddingTeam />);

            expect(document.body.textContent).toContain(
                'Aucun lien en attente.',
            );
        });
    });
});
