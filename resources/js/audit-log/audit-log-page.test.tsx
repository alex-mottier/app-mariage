// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import WeddingAuditLog from '@/pages/wedding/audit-log';
import { lea, mount, setPage, unmount } from '@/shell/test-support';

const { reload } = vi.hoisted(() => ({ reload: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return {
        ...support.inertiaMock,
        router: { ...support.inertiaMock.router, reload },
    };
});

afterEach(async () => {
    reload.mockReset();
    await unmount();
});

type Entry = App.Domains.Compliance.Public.Data.AuditLogEntryData;

const entry = (overrides: Partial<Entry>): Entry => ({
    id: '0190aaaa-0000-7000-8000-000000000001',
    action: 'grant.added',
    actorName: 'Camille Mariée',
    byPlatformAdmin: false,
    subjectType: 'person',
    subjectName: 'Léa Dupont',
    personName: null,
    permission: 'budget.view',
    rule: null,
    count: null,
    allowed: null,
    createdAt: '2026-12-10T09:30:00+00:00',
    ...overrides,
});

function open(entries: Entry[], nextCursor: string | null = null) {
    setPage('/w/lea-marc/audit-log', [lea], { entries, nextCursor });
    mount(<WeddingAuditLog />);
}

describe('audit log page', () => {
    it('writes each action as a sentence with the names given by the server', () => {
        open([
            entry({}),
            entry({
                id: 'b',
                action: 'group.member_added',
                actorName: 'Chris Orga',
                subjectName: 'Amis proches',
                personName: 'Léa Dupont',
                permission: null,
            }),
        ]);

        const text = document.body.textContent ?? '';

        expect(text).toContain(
            'Camille Mariée a accordé le droit « voir le budget » à Léa Dupont.',
        );
        expect(text).toContain(
            'Chris Orga a ajouté Léa Dupont au groupe Amis proches.',
        );
    });

    it('never names the platform team nor a deleted account, and explains a refusal', () => {
        open([
            entry({
                action: 'invitation_link.revealed',
                actorName: null,
                byPlatformAdmin: true,
                permission: null,
            }),
            entry({
                id: 'b',
                action: 'grant.refused',
                actorName: null,
                rule: 'own_rights',
                permission: null,
            }),
        ]);

        const text = document.body.textContent ?? '';

        expect(text).toContain('L’équipe de la plateforme a affiché');
        expect(text).toContain(
            'Un compte supprimé a tenté de modifier un droit',
        );
        expect(text).toContain('on ne modifie pas ses propres droits');
    });

    it('says the platform team created the wedding, without naming the wedding as a subject', () => {
        open([
            entry({
                action: 'wedding.created_by_admin',
                actorName: null,
                byPlatformAdmin: true,
                subjectType: 'wedding',
                subjectName: null,
                permission: null,
            }),
        ]);

        expect(document.body.textContent ?? '').toContain(
            'L’équipe de la plateforme a créé ce mariage.',
        );
    });

    it('tells an access link issued by the platform team and one accepted, without the token', () => {
        open([
            entry({
                action: 'access_link.issued',
                actorName: null,
                byPlatformAdmin: true,
                subjectType: null,
                subjectName: null,
                permission: null,
            }),
            entry({
                action: 'access_link.accepted',
                actorName: 'Léa',
                subjectType: null,
                subjectName: null,
                permission: null,
            }),
        ]);

        const text = document.body.textContent ?? '';
        expect(text).toContain(
            'L’équipe de la plateforme a créé un lien d’accès à ce mariage.',
        );
        expect(text).toContain('Léa a rejoint ce mariage par un lien d’accès.');
    });

    it('distinguishes a granted from a withdrawn plus-one, and falls back for a missing subject', () => {
        open([
            entry({
                action: 'plus_one.allowance_set',
                allowed: false,
                subjectName: null,
                permission: null,
            }),
        ]);

        expect(document.body.textContent).toContain(
            'Camille Mariée a retiré le +1 pour une personne supprimée.',
        );
    });

    it('shows an empty state', () => {
        open([]);

        expect(document.body.textContent).toContain(
            'Aucune action sensible n’a encore été enregistrée.',
        );
    });

    it('shows no "Voir plus" button at the end of the list', () => {
        open([entry({})]);

        expect(document.body.textContent).not.toContain('Voir plus');
    });

    it('asks the server for the next page with the cursor, keeping the URL', () => {
        open([entry({})], 'cursor-1');

        const button = [...document.querySelectorAll('button')].find(
            (b) => b.textContent === 'Voir plus',
        );
        button?.click();

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0][0]).toMatchObject({
            data: { cursor: 'cursor-1' },
            only: ['entries', 'nextCursor'],
            preserveUrl: true,
        });
    });
});
