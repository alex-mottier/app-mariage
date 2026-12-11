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

    it('shows no household link for a person without household, but still opens the person', () => {
        mount(
            <PeopleTable
                rows={[person({ householdId: null, householdName: null })]}
                url={url}
            />,
        );

        const list = document.querySelector('[data-test="guest-list"]')!;

        expect(list.textContent).not.toContain('—');
        expect(list.querySelectorAll('a')).toHaveLength(1);
        expect(list.querySelector('a')?.getAttribute('href')).toContain(
            'panel=person%3Ap1',
        );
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
