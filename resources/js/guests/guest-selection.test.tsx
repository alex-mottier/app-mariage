// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { PeopleTable } from './guest-table';
import { t } from './t';
import { mount, unmount } from '@/shell/test-support';

vi.mock('@inertiajs/react', () =>
    import('@/shell/test-support').then((m) => m.inertiaMock),
);

afterEach(unmount);

const url = '/w/lea-marc/guests';

const person = (
    overrides: Partial<App.Domains.Guests.Public.Data.GuestPersonRowData>,
): App.Domains.Guests.Public.Data.GuestPersonRowData => ({
    id: 'p1',
    name: 'Marie Martin',
    kind: 'adult',
    householdId: null,
    householdName: null,
    groups: [],
    response: 'pending',
    ...overrides,
});

const selection = (selected: string[]) => ({
    selected: new Set(selected),
    onToggle: vi.fn(),
    onToggleAll: vi.fn(),
});

describe('selection column (task 26)', () => {
    it('has no checkbox without the selection prop (no guests.edit)', () => {
        mount(<PeopleTable rows={[person({})]} url={url} />);

        expect(document.querySelector('[role="checkbox"]')).toBeNull();
    });

    it('names each checkbox after the person, shows the state and reports the toggled id', () => {
        const handlers = selection(['p1']);

        mount(
            <PeopleTable
                rows={[person({}), person({ id: 'p2', name: 'Paul Martin' })]}
                url={url}
                selection={handlers}
            />,
        );

        document
            .querySelector<HTMLElement>(
                `[aria-label="${t('guests.select.row', { name: 'Paul Martin' })}"]`,
            )
            ?.click();

        expect(handlers.onToggle).toHaveBeenCalledWith('p2');
        expect(
            document
                .querySelector(
                    `[aria-label="${t('guests.select.row', { name: 'Marie Martin' })}"]`,
                )
                ?.getAttribute('aria-checked'),
        ).toBe('true');
    });

    it('offers a select-all checkbox in the header', () => {
        const handlers = selection([]);

        mount(
            <PeopleTable rows={[person({})]} url={url} selection={handlers} />,
        );

        document
            .querySelector<HTMLElement>(
                `[aria-label="${t('guests.select.all')}"]`,
            )
            ?.click();

        expect(handlers.onToggleAll).toHaveBeenCalledTimes(1);
    });
});
