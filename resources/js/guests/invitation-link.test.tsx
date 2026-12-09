// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    CopyInvitationLinkButton,
    InvitationLinkSection,
    linkDate,
} from './invitation-link';
import { click, lea, mount, setPage, unmount } from '@/shell/test-support';

const mocks = vi.hoisted(() => ({
    post: vi.fn(),
    delete: vi.fn(),
    httpPost: vi.fn(),
    writeText: vi.fn(),
    success: vi.fn(),
    error: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return {
        ...support.inertiaMock,
        router: { post: mocks.post, delete: mocks.delete },
        useHttp: () => ({ post: mocks.httpPost, processing: false }),
    };
});
vi.mock('sonner', () => ({
    toast: { success: mocks.success, error: mocks.error },
}));

afterEach(async () => {
    vi.clearAllMocks();
    await unmount();
});

const ID = '0190aaaa-0000-7000-8000-000000000001';
const BASE = `/w/lea-marc/guests/households/${ID}/invitation-link`;

function open(
    link: { active: boolean; createdAt: string | null } | null,
): void {
    setPage(`/w/lea-marc/guests?panel=household:${ID}`, [lea], {
        invitationLink: link,
    });
}

const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find((b) =>
        b.textContent?.includes(label),
    ) ?? null;

describe('InvitationLinkSection', () => {
    it('shows nothing without the right to manage links (null prop)', () => {
        open(null);
        mount(<InvitationLinkSection householdId={ID} />);

        expect(document.body.textContent).toBe('');
    });

    it('offers to create a link when the household has none, with a POST', () => {
        open({ active: false, createdAt: null });
        mount(<InvitationLinkSection householdId={ID} />);

        expect(document.body.textContent).toContain('pas encore de lien');
        click(button('Créer le lien')!);

        expect(mocks.post).toHaveBeenCalledWith(
            BASE,
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('states the date of an active link, never the link itself', () => {
        open({ active: true, createdAt: '2026-12-09T10:00:00+00:00' });
        mount(<InvitationLinkSection householdId={ID} />);

        expect(document.body.textContent).toContain('Lien actif, créé le');
        expect(document.body.textContent).not.toContain('/i/');
    });

    it('asks for a confirmation before revoking, then sends DELETE', () => {
        open({ active: true, createdAt: '2026-12-09T10:00:00+00:00' });
        mount(<InvitationLinkSection householdId={ID} />);

        click(button('Révoquer')!);

        expect(mocks.delete).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain('Révoquer le lien ?');

        click(button('Révoquer le lien')!);

        expect(mocks.delete).toHaveBeenCalledWith(
            BASE,
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('asks for a confirmation before replacing, then sends POST to regenerate', () => {
        open({ active: true, createdAt: '2026-12-09T10:00:00+00:00' });
        mount(<InvitationLinkSection householdId={ID} />);

        click(button('Remplacer')!);

        expect(mocks.post).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain(
            'L’ancien cesse de fonctionner',
        );

        click(button('Remplacer le lien')!);

        expect(mocks.post).toHaveBeenCalledWith(
            `${BASE}/regenerate`,
            {},
            expect.anything(),
        );
    });
});

describe('CopyInvitationLinkButton', () => {
    it('is absent without an active link', () => {
        open({ active: false, createdAt: null });
        mount(<CopyInvitationLinkButton householdId={ID} />);

        expect(document.body.textContent).toBe('');
    });

    it('reads the link on demand, copies it and announces it', async () => {
        Object.defineProperty(navigator, 'clipboard', {
            value: { writeText: mocks.writeText },
            configurable: true,
        });
        mocks.httpPost.mockResolvedValue({
            url: 'https://lea-marc.invites.localhost:8443/i/abc',
        });
        open({ active: true, createdAt: '2026-12-09T10:00:00+00:00' });
        mount(<CopyInvitationLinkButton householdId={ID} />);

        click(button('Copier le lien')!);
        await vi.waitFor(() => expect(mocks.success).toHaveBeenCalled());

        expect(mocks.httpPost).toHaveBeenCalledWith(`${BASE}/reveal`);
        expect(mocks.writeText).toHaveBeenCalledWith(
            'https://lea-marc.invites.localhost:8443/i/abc',
        );
        expect(mocks.success).toHaveBeenCalledWith('Lien du foyer copié');
    });

    it('announces a failure when the link cannot be read', async () => {
        mocks.httpPost.mockRejectedValue(new Error('404'));
        open({ active: true, createdAt: '2026-12-09T10:00:00+00:00' });
        mount(<CopyInvitationLinkButton householdId={ID} />);

        click(button('Copier le lien')!);
        await vi.waitFor(() => expect(mocks.error).toHaveBeenCalled());

        expect(mocks.writeText).not.toHaveBeenCalled();
    });
});

describe('linkDate', () => {
    it('formats in French and tolerates no date', () => {
        expect(linkDate(null)).toBe('');
        expect(linkDate('2026-12-09T10:00:00+00:00')).toContain('2026');
    });
});
