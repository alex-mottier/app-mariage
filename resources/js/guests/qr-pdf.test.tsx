// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { QR_PDF_POLL_MS, QrPdfSection, expiryText } from './qr-pdf';
import { click, lea, mount, setPage, unmount } from '@/shell/test-support';

const mocks = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return {
        ...support.inertiaMock,
        router: { post: mocks.post, reload: mocks.reload },
    };
});

afterEach(async () => {
    vi.useRealTimers();
    vi.clearAllMocks();
    await unmount();
});

const ID = '0190aaaa-0000-7000-8000-000000000009';

function open(
    qrPdf: Record<string, unknown> | null,
    errors: Record<string, string> = {},
): void {
    setPage('/w/lea-marc/guests', [lea], { qrPdf, errors });
}

const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find((b) =>
        b.textContent?.includes(label),
    ) ?? null;

const pdf = (status: string, extra: Record<string, unknown> = {}) => ({
    id: ID,
    status,
    households: 3,
    skipped: 0,
    expiresAt: null,
    ...extra,
});

describe('QrPdfSection', () => {
    it('offers to generate the PDF and posts to the wedding route', () => {
        open(null);
        mount(<QrPdfSection />);

        click(button('Générer le PDF des QR')!);

        expect(mocks.post).toHaveBeenCalledWith(
            '/w/lea-marc/guests/qr-pdf',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows a preparing state, disables the button and refreshes only the PDF state', () => {
        vi.useFakeTimers();
        open(pdf('processing'));
        mount(<QrPdfSection />);

        expect(document.body.textContent).toContain('En préparation');
        expect(button('Générer le PDF des QR')!.disabled).toBe(true);

        vi.advanceTimersByTime(QR_PDF_POLL_MS);

        expect(mocks.reload).toHaveBeenCalledWith({ only: ['qrPdf'] });
    });

    it('links to the authenticated download route once ready, with the expiry and the skipped households', () => {
        open(
            pdf('ready', {
                skipped: 2,
                expiresAt: '2026-12-12T10:00:00+00:00',
            }),
        );
        mount(<QrPdfSection />);

        const link = document.querySelector('a');

        expect(link?.getAttribute('href')).toBe(
            `/w/lea-marc/guests/qr-pdf/${ID}`,
        );
        expect(document.body.textContent).toContain('3 foyers');
        expect(document.body.textContent).toContain(
            '2 foyers n’ont pas de lien actif',
        );
        expect(document.body.textContent).toContain(
            expiryText('2026-12-12T10:00:00+00:00'),
        );
        expect(document.body.textContent).not.toContain('/i/');
    });

    it('says when the PDF has expired and offers a new one', () => {
        open(pdf('expired'));
        mount(<QrPdfSection />);

        expect(document.querySelector('a')).toBeNull();
        expect(document.body.textContent).toContain('Le fichier a été effacé');
        expect(button('Générer le PDF des QR')!.disabled).toBe(false);
    });

    it('shows the refusal when no household has a link', () => {
        open(null, { qrPdf: 'Aucun foyer n’a de lien d’invitation actif.' });
        mount(<QrPdfSection />);

        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Aucun foyer',
        );
    });
});
