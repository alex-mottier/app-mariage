// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { WeddingPicker } from './wedding-picker';
import type { ShellWedding } from './weddings';
import {
    byRole,
    camille,
    lea,
    visit,
    mount,
    press,
    sarah,
    sofia,
    type,
    unmount,
} from './test-support';

vi.mock('@inertiajs/react', () =>
    import('./test-support').then((m) => m.inertiaMock),
);

const today = new Date(2026, 11, 4);
const weddings = [sofia, camille, lea, sarah];

afterEach(() => {
    visit.mockClear();

    return unmount();
});

function setup(onPick = vi.fn(), list: ShellWedding[] = weddings) {
    mount(
        <WeddingPicker
            weddings={list}
            currentSlug="lea-marc"
            today={today}
            onPick={onPick}
        />,
    );
    const input =
        document.querySelector<HTMLInputElement>('[role="combobox"]')!;

    return { input, onPick };
}

describe('WeddingPicker (keyboard)', () => {
    it('is a labelled combobox controlling a listbox, grouped upcoming then celebrated', () => {
        const { input } = setup();
        const listbox = byRole('listbox')[0];

        expect(input.getAttribute('aria-controls')).toBe(listbox.id);
        expect(input.getAttribute('aria-label')).toBe('Rechercher un mariage');
        expect(
            byRole('group').map((g) => g.getAttribute('aria-label')),
        ).toEqual(['À venir', 'Célébrés']);
        expect(byRole('option').map((o) => o.textContent)).toEqual([
            expect.stringContaining('Sofia & Nathan'),
            expect.stringContaining('Camille & Jonas'),
            expect.stringContaining('Léa & Marc'),
            expect.stringContaining('Sarah & David'),
        ]);
    });

    it('moves the active option with the arrows and announces it through aria-activedescendant', () => {
        const { input } = setup();
        const options = byRole('option');

        expect(input.getAttribute('aria-activedescendant')).toBe(options[0].id);
        expect(options[0].getAttribute('aria-selected')).toBe('true');

        press(input, 'ArrowDown');
        press(input, 'ArrowDown');

        expect(input.getAttribute('aria-activedescendant')).toBe(options[2].id);
        expect(options[2].getAttribute('aria-selected')).toBe('true');

        press(input, 'ArrowUp');

        expect(input.getAttribute('aria-activedescendant')).toBe(options[1].id);

        press(input, 'End');
        expect(input.getAttribute('aria-activedescendant')).toBe(options[3].id);
        press(input, 'Home');
        expect(input.getAttribute('aria-activedescendant')).toBe(options[0].id);
    });

    it('picks the active wedding with Enter', () => {
        const { input, onPick } = setup();

        press(input, 'ArrowDown');
        press(input, 'Enter');

        expect(onPick).toHaveBeenCalledWith(camille);
    });

    it('filters while typing (accents and case ignored) and picks the first match', () => {
        const { input, onPick } = setup();

        type(input, 'LEA');

        expect(byRole('option')).toHaveLength(1);

        press(input, 'Enter');

        expect(onPick).toHaveBeenCalledWith(lea);
    });

    it('says so, and picks nothing, when no wedding matches', () => {
        const { input, onPick } = setup();

        type(input, 'zzz');
        press(input, 'Enter');

        expect(byRole('option')).toHaveLength(0);
        expect(byRole('status')[0].textContent).toContain(
            'Aucun mariage ne correspond à « zzz »',
        );
        expect(onPick).not.toHaveBeenCalled();
    });

    it('tells the current wedding to screen readers and shows a countdown for the others', () => {
        setup();
        const [first, , third] = byRole('option');

        expect(first.textContent).toContain('J−141');
        expect(third.textContent).toContain('Mariage actuel');
        expect(third.textContent).not.toContain('J−');
    });
});

describe('WeddingPicker (pins and recents)', () => {
    const pinned = { ...camille, pinRank: 1 };
    const recent = { ...lea, recentRank: 1 };

    it('lists the pinned, then the recents, then the rest, each wedding once, and says which are pinned', () => {
        setup(vi.fn(), [sofia, pinned, recent, sarah]);

        expect(
            byRole('group').map((g) => g.getAttribute('aria-label')),
        ).toEqual(['Épinglés', 'Récents', 'À venir', 'Célébrés']);
        expect(byRole('option').map((o) => o.textContent)).toEqual([
            expect.stringContaining('Camille & Jonas'),
            expect.stringContaining('Léa & Marc'),
            expect.stringContaining('Sofia & Nathan'),
            expect.stringContaining('Sarah & David'),
        ]);
        expect(byRole('option')[0].textContent).toContain('Épinglé');
        expect(byRole('option')[1].textContent).not.toContain('Épinglé');
    });

    it('pins the active wedding with Shift+Enter, without picking it', () => {
        const { input, onPick } = setup();

        press(input, 'ArrowDown');
        press(input, 'Enter', { shiftKey: true });

        expect(visit).toHaveBeenCalledWith(
            { url: '/w/camille-jonas/pin', method: 'post' },
            expect.objectContaining({ only: ['weddings'] }),
        );
        expect(onPick).not.toHaveBeenCalled();
    });

    it('unpins an already pinned wedding with Shift+Enter', () => {
        const { input } = setup(vi.fn(), [sofia, pinned, lea, sarah]);

        press(input, 'Enter', { shiftKey: true });

        expect(visit).toHaveBeenCalledWith(
            { url: '/w/camille-jonas/unpin', method: 'post' },
            expect.anything(),
        );
    });

    it('keeps the active option on the same wedding when the list is reordered', () => {
        const element = (list: ShellWedding[]) => (
            <WeddingPicker
                weddings={list}
                currentSlug={null}
                today={today}
                onPick={vi.fn()}
            />
        );
        const { rerender } = mount(element([sofia, camille, lea]));
        const input =
            document.querySelector<HTMLInputElement>('[role="combobox"]')!;
        const active = () =>
            document.getElementById(
                input.getAttribute('aria-activedescendant') ?? '',
            )?.textContent;

        press(input, 'ArrowDown');
        press(input, 'ArrowDown');
        expect(active()).toContain('Léa & Marc');

        // Léa vient d'être épinglée : elle passe en tête de liste, l'option active reste la sienne.
        rerender(element([sofia, camille, { ...lea, pinRank: 1 }]));

        expect(active()).toContain('Léa & Marc');
    });
});
