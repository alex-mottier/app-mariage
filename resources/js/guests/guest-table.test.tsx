// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { HouseholdsTable, PeopleTable } from './guest-table';
import { mount, unmount, visit } from '@/shell/test-support';

vi.mock('@inertiajs/react', () =>
    import('@/shell/test-support').then((m) => m.inertiaMock),
);

afterEach(unmount);

const url = '/w/lea-marc/guests?page=2';
const householdId = '0190aaaa-0000-7000-8000-000000000001';

const person = (
    overrides: Partial<App.Domains.Guests.Public.Data.GuestPersonRowData>,
): App.Domains.Guests.Public.Data.GuestPersonRowData => ({
    plusOneAllowed: false,
    plusOneName: null,
    plusOneOfName: null,
    id: 'p1',
    name: 'Marie Martin',
    kind: 'adult',
    householdId,
    householdName: 'Famille Martin',
    groups: [],
    response: 'pending',
    ...overrides,
});

describe('guest list on a phone (stacked rows)', () => {
    it('opens the person panel from a person row, with an accessible name', () => {
        mount(<PeopleTable rows={[person({})]} url={url} />);

        const link = document.querySelector<HTMLAnchorElement>(
            '[data-test="guest-list"] a',
        )!;

        expect(link.textContent).toBe('Marie Martin');
        expect(link.getAttribute('href')).toBe(
            '/w/lea-marc/guests?page=2&panel=person%3Ap1',
        );
        expect(link.getAttribute('aria-label')).toBe(
            'Ouvrir la fiche de Marie Martin',
        );
    });

    it('shows the plus-one of a row: allowance, name of the plus-one, or "plus-one of"', () => {
        mount(
            <PeopleTable
                rows={[
                    person({ id: 'a', name: 'Anne', plusOneAllowed: true }),
                    person({
                        id: 'b',
                        name: 'Bob',
                        plusOneAllowed: true,
                        plusOneName: 'Paul Durand',
                    }),
                    person({ id: 'c', name: 'Paul', plusOneOfName: 'Bob' }),
                    person({ id: 'd', name: 'Dora' }),
                ]}
                url={url}
            />,
        );

        const text = document.querySelector(
            '[data-test="guest-list"]',
        )!.textContent;

        expect(text).toContain('+1 accordé');
        expect(text).toContain('+1 : Paul Durand');
        expect(text).toContain('+1 de Bob');
        expect(text?.match(/\+1/g)).toHaveLength(3);
    });

    it('opens the household panel from the household name of a person row', () => {
        mount(<PeopleTable rows={[person({})]} url={url} />);

        const link = document.querySelector<HTMLAnchorElement>(
            '[data-test="guest-list"] a[href*="household"]',
        )!;

        expect(link.textContent).toBe('Famille Martin');
        expect(link.getAttribute('href')).toBe(
            `/w/lea-marc/guests?page=2&panel=household%3A${householdId}`,
        );
        expect(link.getAttribute('aria-label')).toContain('Famille Martin');
    });

    it('opens the person panel when the row itself is clicked, not when a link inside is', () => {
        mount(<PeopleTable rows={[person({})]} url={url} />);
        visit.mockClear();

        const row = document.querySelector<HTMLElement>(
            '[data-test="guest-list"] li',
        )!;

        row.querySelector<HTMLElement>('p + p')!.click();
        expect(visit).toHaveBeenCalledWith(
            '/w/lea-marc/guests?page=2&panel=person%3Ap1',
            { preserveScroll: true, preserveState: true },
        );

        visit.mockClear();
        row.querySelector<HTMLAnchorElement>('a[href*="household"]')!.click();
        expect(visit).not.toHaveBeenCalled();
    });

    it('opens the household panel from a household row', () => {
        mount(
            <HouseholdsTable
                rows={[
                    {
                        id: householdId,
                        name: 'Famille Martin',
                        members: ['Marie'],
                        groups: [],
                        response: 'pending',
                        answered: 1,
                        total: 2,
                    },
                ]}
                url={url}
            />,
        );

        const link = document.querySelector<HTMLAnchorElement>(
            '[data-test="guest-list"] a',
        )!;

        expect(link.getAttribute('href')).toContain(
            `panel=household%3A${householdId}`,
        );
    });

    it('shows the answered over total of a household, and the status of a person', () => {
        mount(
            <>
                <HouseholdsTable
                    rows={[
                        {
                            id: householdId,
                            name: 'Famille Martin',
                            members: ['Marie', 'Paul', 'Zoé'],
                            groups: [],
                            response: 'pending',
                            answered: 2,
                            total: 3,
                        },
                    ]}
                    url={url}
                />
                <PeopleTable
                    rows={[
                        person({ response: 'answered' }),
                        person({ id: 'p2', response: 'none' }),
                    ]}
                    url={url}
                />
            </>,
        );

        const badges = [...document.querySelectorAll('[data-slot="badge"]')];
        const texts = badges.map((badge) => badge.textContent);

        expect(texts).toContain('2/3');
        expect(texts).toContain('Répondu');
        expect(texts).toContain('Sans événement');
        expect(
            document.querySelector('[aria-label*="2 réponse(s) sur 3"]'),
        ).not.toBeNull();
    });
});
