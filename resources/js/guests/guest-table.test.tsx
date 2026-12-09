// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { HouseholdsTable, PeopleTable } from './guest-table';
import { mount, unmount } from '@/shell/test-support';

vi.mock('@inertiajs/react', () =>
    import('@/shell/test-support').then((m) => m.inertiaMock),
);

afterEach(unmount);

const url = '/w/lea-marc/guests?page=2';
const householdId = '0190aaaa-0000-7000-8000-000000000001';

const person = (
    overrides: Partial<App.Domains.Guests.Public.Data.GuestPersonRowData>,
): App.Domains.Guests.Public.Data.GuestPersonRowData => ({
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
    it('opens the household panel from a person row, with an accessible name', () => {
        mount(<PeopleTable rows={[person({})]} url={url} />);

        const link = document.querySelector<HTMLAnchorElement>(
            '[data-test="guest-list"] a',
        )!;

        expect(link.textContent).toBe('Marie Martin');
        expect(link.getAttribute('href')).toBe(
            `/w/lea-marc/guests?page=2&panel=household%3A${householdId}`,
        );
        expect(link.getAttribute('aria-label')).toContain('Famille Martin');
    });

    it('leaves a person without household as plain text', () => {
        mount(
            <PeopleTable
                rows={[person({ householdId: null, householdName: null })]}
                url={url}
            />,
        );

        const list = document.querySelector('[data-test="guest-list"]')!;

        expect(list.querySelector('a')).toBeNull();
        expect(list.textContent).toContain('Marie Martin');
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
});
