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

describe('selection bar (task 26b)', () => {
    const bar = async (personIds: string[]) => {
        const { SelectionBar } = await import('./group-actions');

        mount(
            <SelectionBar
                slug="lea-marc"
                groups={[{ id: 'g1', name: 'Amis' }]}
                personIds={personIds}
                onDone={vi.fn()}
                onClear={vi.fn()}
            />,
        );
    };
    const addButton = () =>
        Array.from(document.querySelectorAll('button')).find((button) =>
            button.textContent?.includes('Ajouter au groupe'),
        )!;

    it('is there without a selection, tells what to do and keeps the add button disabled', async () => {
        await bar([]);

        expect(
            document.querySelector('[data-test="selection-bar"]'),
        ).not.toBeNull();
        expect(document.body.textContent).toContain(t('guests.selection.hint'));
        expect(addButton().disabled).toBe(true);
        expect(document.body.textContent).not.toContain(
            t('guests.selection.clear'),
        );
    });

    it('announces the count, enables the add button and offers to clear', async () => {
        await bar(['p1', 'p2']);

        const status = document.querySelector(
            '[data-test="selection-bar"] [role="status"]',
        );

        expect(status?.textContent).toBe(
            t('guests.selection.count', { count: 2 }),
        );
        expect(addButton().disabled).toBe(false);
        expect(document.body.textContent).toContain(
            t('guests.selection.clear'),
        );
    });
});
