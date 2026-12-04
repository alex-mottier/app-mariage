import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';

const visit = vi.fn();
const message = vi.fn();

vi.mock('@inertiajs/react', () => ({ router: { visit } }));
vi.mock('sonner', () => ({ toast: { message } }));

const { switchToWedding } = await import('./switch-wedding');

const lea = {
    slug: 'lea-marc',
    partnerOne: 'Léa',
    partnerTwo: 'Marc',
    date: '2027-06-13',
    venue: null,
    pinRank: null,
    recentRank: null,
};

beforeEach(() => {
    visit.mockReset();
    message.mockReset();
});

describe('switchToWedding', () => {
    it('opens the wedding home without announcing anything before the visit ends', () => {
        switchToWedding(lea);

        expect(visit).toHaveBeenCalledOnce();
        expect(
            String(visit.mock.calls[0][0].url ?? visit.mock.calls[0][0]),
        ).toContain('lea-marc');
        expect(message).not.toHaveBeenCalled();
    });

    it('announces the new wedding once the visit has succeeded', () => {
        switchToWedding(lea);
        visit.mock.calls[0][1].onSuccess();

        expect(message).toHaveBeenCalledWith(
            expect.stringContaining('Léa & Marc'),
        );
    });
});
