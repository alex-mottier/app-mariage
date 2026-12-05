import { LayoutGrid } from 'lucide-react';
import { describe, expect, it } from 'vite-plus/test';
import { buildPaletteItems, type PaletteContext } from './palette';
import type { ShellNavItem } from './nav';
import type { ShellWedding } from './weddings';

const wedding = (
    slug: string,
    one: string,
    two: string,
    date: string,
): ShellWedding => ({
    slug,
    partnerOne: one,
    partnerTwo: two,
    date,
    pinRank: null,
    recentRank: null,
    venue: null,
});

const lea = wedding('lea-marc', 'Léa', 'Marc', '2027-06-13');
const sofia = wedding('sofia-nathan', 'Sofia', 'Nathan', '2027-04-24');
const camille = wedding('camille-jonas', 'Camille', 'Jonas', '2027-05-08');
const manon = wedding('manon-remi', 'Manon', 'Rémi', '2027-05-22');
const sarah = wedding('sarah-david', 'Sarah', 'David', '2026-09-12');

const nav: ShellNavItem[] = [
    {
        key: 'home',
        icon: LayoutGrid,
        href: '/w/lea-marc',
        primary: true,
        shortcut: 'a',
        permission: null,
    },
];

function context(overrides: Partial<PaletteContext> = {}): PaletteContext {
    return {
        query: '',
        scope: null,
        nav,
        weddings: [sofia, camille, manon, lea],
        currentSlug: 'lea-marc',
        previousSlug: 'sofia-nathan',
        weddingsHref: '/weddings',
        weddingHref: (slug) => `/w/${slug}`,
        countdown: () => 'J−1',
        today: new Date(2026, 11, 4),
        weddingsIcon: LayoutGrid,
        ...overrides,
    };
}

const ids = (items: { id: string }[]) => items.map((item) => item.id);

describe('buildPaletteItems', () => {
    it('without input: the pages, then "back to the previous" and the first weddings', () => {
        expect(ids(buildPaletteItems(context()))).toEqual([
            'goto-home',
            'goto-weddings',
            'previous',
            'wedding-sofia-nathan',
            'wedding-camille-jonas',
            'wedding-manon-remi',
        ]);
    });

    it('without input and without a previous wedding: exactly three weddings', () => {
        expect(ids(buildPaletteItems(context({ previousSlug: null })))).toEqual(
            [
                'goto-home',
                'goto-weddings',
                'wedding-sofia-nathan',
                'wedding-camille-jonas',
                'wedding-manon-remi',
            ],
        );
    });

    it('with the @ filter: only weddings, the previous one first', () => {
        const items = buildPaletteItems(context({ scope: 'weddings' }));

        expect(items[0].id).toBe('previous');
        expect(items[0].label).toBe('Revenir à Sofia & Nathan');
        expect(items.every((item) => item.group === 'weddings')).toBe(true);
        expect(items).toHaveLength(5);
    });

    it('narrows weddings by names, accents and year, and drops "previous" while typing', () => {
        const items = buildPaletteItems(
            context({ scope: 'weddings', query: 'REMI' }),
        );

        expect(ids(items)).toEqual(['wedding-manon-remi']);
    });

    it('marks the open wedding for screen readers instead of a countdown', () => {
        const items = buildPaletteItems(context({ scope: 'weddings' }));
        const current = items.find((item) => item.id === 'wedding-lea-marc');

        expect(current?.srHint).toBe('mariage actuel');
        expect(current?.hint).toBeUndefined();
    });

    it('offers no wedding at all with a single wedding (no switcher, no @)', () => {
        const items = buildPaletteItems(
            context({ weddings: [lea], previousSlug: null }),
        );

        expect(ids(items)).toEqual(['goto-home']);
        expect(
            buildPaletteItems(context({ weddings: [lea], scope: 'weddings' })),
        ).toEqual([]);
    });

    it('filters pages by label', () => {
        expect(ids(buildPaletteItems(context({ query: 'accu' })))).toEqual([
            'goto-home',
        ]);
        expect(buildPaletteItems(context({ query: 'zzz' }))).toEqual([]);
    });

    it('never lists a wedding that is not in the account list', () => {
        const items = buildPaletteItems(
            context({ previousSlug: 'bravo', weddings: [lea, sofia] }),
        );

        expect(items.some((item) => item.href.includes('bravo'))).toBe(false);
    });

    it('lists celebrated weddings after the upcoming ones', () => {
        const items = buildPaletteItems(
            context({
                scope: 'weddings',
                weddings: [sarah, sofia, camille, lea],
                previousSlug: null,
            }),
        );

        expect(ids(items)).toEqual([
            'wedding-sofia-nathan',
            'wedding-camille-jonas',
            'wedding-lea-marc',
            'wedding-sarah-david',
        ]);
    });
});
