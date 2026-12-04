import { describe, expect, it } from 'vite-plus/test';
import {
    daysUntil,
    filterWeddings,
    groupWeddings,
    isCelebrated,
    searchableText,
    shortcutWeddings,
    weddingInitials,
    weddingNames,
    weddingTint,
    type ShellWedding,
} from './weddings';

const wedding = (
    slug: string,
    partnerOne: string | null = null,
    partnerTwo: string | null = null,
    date: string | null = null,
): ShellWedding => ({ slug, partnerOne, partnerTwo, date });

const today = new Date(2026, 11, 4);

describe('weddingNames', () => {
    it('joins both partners, falls back to one name then to the slug', () => {
        expect(weddingNames(wedding('lm', 'Léa', 'Marc'))).toBe('Léa & Marc');
        expect(weddingNames(wedding('lm', 'Léa'))).toBe('Léa');
        expect(weddingNames(wedding('lm', null, 'Marc'))).toBe('Marc');
        expect(weddingNames(wedding('lea-marc'))).toBe('lea-marc');
    });
});

describe('weddingInitials', () => {
    it('shows both initials, one initial, or the first letters of the slug', () => {
        expect(weddingInitials(wedding('x', 'Léa', 'Marc'))).toBe('L&M');
        expect(weddingInitials(wedding('x', 'léa'))).toBe('L');
        expect(weddingInitials(wedding('demo'))).toBe('DE');
    });
});

describe('weddingTint', () => {
    it('is stable per slug and in 1..5', () => {
        for (const slug of ['alpha', 'bravo', 'lea-marc', 'x', 'demo']) {
            const tint = weddingTint(slug);

            expect(tint).toBe(weddingTint(slug));
            expect([1, 2, 3, 4, 5]).toContain(tint);
        }
    });

    it('spreads different slugs over several tints', () => {
        const tints = new Set(
            ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'].map(weddingTint),
        );

        expect(tints.size).toBeGreaterThan(2);
    });
});

describe('daysUntil', () => {
    it('counts calendar days, whatever the hour', () => {
        expect(daysUntil('2026-12-05', today)).toBe(1);
        expect(daysUntil('2026-12-04', new Date(2026, 11, 4, 23, 59))).toBe(0);
        expect(daysUntil('2027-06-13', today)).toBe(191);
        expect(daysUntil('2026-12-03', today)).toBe(-1);
    });

    it('is null without a (valid) date', () => {
        expect(daysUntil(null, today)).toBeNull();
        expect(daysUntil('pas une date', today)).toBeNull();
    });
});

describe('isCelebrated', () => {
    it('is true only once the day has passed', () => {
        expect(
            isCelebrated(wedding('a', null, null, '2026-12-03'), today),
        ).toBe(true);
        expect(
            isCelebrated(wedding('a', null, null, '2026-12-04'), today),
        ).toBe(false);
        expect(isCelebrated(wedding('a'), today)).toBe(false);
    });
});

describe('filterWeddings', () => {
    const list = [
        wedding('lea-marc', 'Léa', 'Marc', '2027-06-13'),
        wedding('sofia-nathan', 'Sofia', 'Nathan', '2027-04-24'),
    ];

    it('ignores case and accents, on names, slug and year', () => {
        expect(filterWeddings(list, 'LEA').map((w) => w.slug)).toEqual([
            'lea-marc',
        ]);
        expect(filterWeddings(list, 'nath').map((w) => w.slug)).toEqual([
            'sofia-nathan',
        ]);
        expect(filterWeddings(list, '2027')).toHaveLength(2);
        expect(filterWeddings(list, 'zzz')).toEqual([]);
        expect(filterWeddings(list, '  ')).toHaveLength(2);
    });

    it('has a searchable text without accents', () => {
        expect(searchableText(wedding('x', 'Zoé', 'Rémi'))).toContain(
            'zoe & remi',
        );
    });
});

describe('groupWeddings', () => {
    it('splits upcoming and celebrated, keeping the given order', () => {
        const list = [
            wedding('past', 'A', 'B', '2026-09-12'),
            wedding('soon', 'C', 'D', '2027-04-24'),
            wedding('later', 'E', 'F', '2027-06-13'),
            wedding('tbd'),
        ];

        const groups = groupWeddings(list, today);

        expect(groups.map((g) => [g.key, g.items.map((w) => w.slug)])).toEqual([
            ['upcoming', ['soon', 'later', 'tbd']],
            ['celebrated', ['past']],
        ]);
    });

    it('omits empty groups', () => {
        expect(groupWeddings([], today)).toEqual([]);
    });
});

describe('shortcutWeddings', () => {
    it('keeps the first nine weddings not yet celebrated, in order', () => {
        const list = [
            wedding('past', null, null, '2026-01-01'),
            ...Array.from({ length: 11 }, (_, i) =>
                wedding(`w${i}`, null, null, `2027-0${(i % 9) + 1}-01`),
            ),
        ];

        const slugs = shortcutWeddings(list, today).map((w) => w.slug);

        expect(slugs).toHaveLength(9);
        expect(slugs).not.toContain('past');
        expect(slugs[0]).toBe('w0');
    });
});
