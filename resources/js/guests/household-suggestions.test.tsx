// @vitest-environment happy-dom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { HouseholdSuggestions } from './household-suggestions';
import { click, mount, unmount } from '@/shell/test-support';

const mocks = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return { ...support.inertiaMock, router: { post: mocks.post } };
});

afterEach(async () => {
    vi.clearAllMocks();
    await unmount();
});

const person = (id: string, firstName: string) => ({
    id,
    firstName,
    lastName: 'Gaillard',
});

const suggestion = (keepId: string, fits = true, mixedFamilyNames = false) => ({
    mixedFamilyNames,
    keepId,
    address: 'Avenue de la Gare 7, 1800 Vevey',
    people: 2,
    fits,
    households: [
        {
            id: keepId,
            name: 'Famille Gaillard',
            people: 1,
            members: [person('p1', 'Paul')],
        },
        {
            id: 'h2',
            name: 'Léa Gaillard',
            people: 1,
            members: [person('p2', 'Léa')],
        },
    ],
});

const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find(
        (b) =>
            b.textContent?.includes(label) ||
            b.getAttribute('aria-label') === label,
    ) ?? null;

describe('HouseholdSuggestions', () => {
    it('renders nothing without a suggestion', () => {
        mount(<HouseholdSuggestions slug="lea-marc" suggestions={[]} />);

        expect(document.body.textContent).toBe('');
    });

    it('accepts one suggestion with its household ids', () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[suggestion('h1')]}
            />,
        );

        click(button('Regrouper (2 personnes)')!);

        expect(mocks.post).toHaveBeenCalledWith(
            '/w/lea-marc/guests/households/merge',
            { household_ids: ['h1', 'h2'] },
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('accepts all suggestions', () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[suggestion('h1')]}
            />,
        );

        click(button('Tout accepter')!);

        expect(mocks.post).toHaveBeenCalledWith(
            '/w/lea-marc/guests/households/merge-all',
            { groups: [['h1', 'h2']] },
            expect.anything(),
        );
    });

    it('marks a mixed group and leaves it out of accept all, announcing the count', () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[suggestion('h1'), suggestion('h3', true, true)]}
            />,
        );

        expect(button('Tout accepter (1)')).not.toBeNull();
        expect(document.body.textContent).not.toContain('Noms différents');

        click(button('Tout accepter')!);

        expect(mocks.post).toHaveBeenCalledWith(
            '/w/lea-marc/guests/households/merge-all',
            { groups: [['h1', 'h2']] },
            expect.anything(),
        );

        click(button('Proposition suivante')!);

        expect(document.body.textContent).toContain(
            'Noms différents : à valider un par un',
        );
        expect(button('Regrouper (2 personnes)')).not.toBeNull();
    });

    it('moves a person to the other household of the suggestion', async () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[suggestion('h1')]}
            />,
        );
        const select = document.querySelector<HTMLSelectElement>(
            'select[aria-label^="Déplacer Paul"]',
        )!;

        expect(Array.from(select.options).map((o) => o.value)).toEqual([
            '',
            'h2',
        ]);

        await act(async () => {
            const setter = Object.getOwnPropertyDescriptor(
                HTMLSelectElement.prototype,
                'value',
            )!.set!;
            setter.call(select, 'h2');
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });

        expect(mocks.post).toHaveBeenCalledWith(
            '/w/lea-marc/guests/people/p1/move',
            { household_id: 'h2' },
            expect.anything(),
        );
    });

    it('pages through the suggestions and hides accept when too big', () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[suggestion('h1'), suggestion('h3', false)]}
            />,
        );

        expect(document.body.textContent).toContain('Proposition 1 sur 2');
        expect(button('Proposition précédente')!.disabled).toBe(true);

        click(button('Proposition suivante')!);

        expect(document.body.textContent).toContain('Proposition 2 sur 2');
        expect(button('Regrouper (2 personnes)')).toBeNull();
        expect(document.body.textContent).toContain('taille maximale');
    });

    it('shows the form error when the group is stale', () => {
        mocks.post.mockImplementation(
            (
                _url: string,
                _data: unknown,
                options: { onError: (e: object) => void },
            ) =>
                options.onError({
                    household_ids: 'Ces foyers ne sont plus à jour.',
                }),
        );
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[suggestion('h1')]}
            />,
        );

        click(button('Regrouper (2 personnes)')!);

        expect(document.querySelector('[role="alert"]')?.textContent).toBe(
            'Ces foyers ne sont plus à jour.',
        );
    });

    it('shows the result of accept all, even with no suggestion left', () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[]}
                result={{ merged: 3, ignored: 2 }}
            />,
        );

        expect(document.querySelector('[role="status"]')?.textContent).toBe(
            '3 regroupés, 2 ignorés car modifiés depuis l’affichage.',
        );
    });

    it('omits the ignored count when nothing was ignored', () => {
        mount(
            <HouseholdSuggestions
                slug="lea-marc"
                suggestions={[]}
                result={{ merged: 1, ignored: 0 }}
            />,
        );

        expect(document.body.textContent).toBe('1 regroupés.');
    });
});
