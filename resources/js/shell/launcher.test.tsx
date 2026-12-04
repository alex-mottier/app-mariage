// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    camille,
    click,
    lea,
    mount,
    setPage,
    sofia,
    unmount,
    visit,
} from './test-support';
import WeddingsIndex from '@/pages/weddings/index';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);

afterEach(() => {
    visit.mockClear();

    return unmount();
});

const names = () =>
    Array.from(document.querySelectorAll('h2')).map((h) => h.textContent);

describe('Mes mariages (pins)', () => {
    it('lists the pinned weddings first, in pin order, then the others by date', () => {
        setPage('/weddings', [
            sofia,
            { ...camille, pinRank: 2 },
            { ...lea, pinRank: 1 },
        ]);
        mount(<WeddingsIndex />);

        expect(names()).toEqual([
            'Léa & Marc',
            'Camille & Jonas',
            'Sofia & Nathan',
        ]);
    });

    it('pins an unpinned wedding and unpins a pinned one from its card, by POST', () => {
        setPage('/weddings', [sofia, { ...lea, pinRank: 1 }]);
        mount(<WeddingsIndex />);

        const [pin, unpin] = ['Sofia', 'Léa'].map((name) =>
            Array.from(
                document.querySelectorAll<HTMLButtonElement>(
                    'button[aria-pressed]',
                ),
            ).find((button) =>
                button.getAttribute('aria-label')?.includes(name),
            )!,
        );
        expect(pin.getAttribute('aria-label')).toBe('Épingler Sofia & Nathan');
        expect(unpin.getAttribute('aria-label')).toBe('Désépingler Léa & Marc');

        expect(pin.getAttribute('aria-pressed')).toBe('false');
        expect(unpin.getAttribute('aria-pressed')).toBe('true');

        click(pin);
        expect(visit).toHaveBeenLastCalledWith(
            { url: '/w/sofia-nathan/pin', method: 'post' },
            expect.objectContaining({ only: ['weddings'] }),
        );

        click(unpin);
        expect(visit).toHaveBeenLastCalledWith(
            { url: '/w/lea-marc/unpin', method: 'post' },
            expect.anything(),
        );
    });
});
