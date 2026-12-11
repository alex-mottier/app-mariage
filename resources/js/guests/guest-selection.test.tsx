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
    plusOneAllowed: false,
    plusOneName: null,
    plusOneOfName: null,
    id: 'p1',
    name: 'Marie Martin',
    kind: 'adult',
    householdId: '0190aaaa-0000-7000-8000-000000000001',
    householdName: 'Famille Martin',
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

    it('is there on a desktop without a selection, tells what to do and keeps the add button disabled', async () => {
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

    it('is hidden on a phone without a selection (hidden below md, flex from md)', async () => {
        await bar([]);

        const classes = document.querySelector(
            '[data-test="selection-bar"]',
        )!.className;

        expect(classes).toMatch(/(^| )hidden( |$)/);
        expect(classes).toContain('md:flex');
    });

    it('announces the count in one status, enables the add button and names the clear button', async () => {
        await bar(['p1', 'p2']);

        const bar_ = document.querySelector('[data-test="selection-bar"]')!;
        const status = bar_.querySelector('[role="status"]');

        expect(bar_.className).not.toMatch(/(^| )hidden( |$)/);
        expect(status?.textContent).toContain(
            t('guests.selection.countShort', { count: 2 }),
        );
        expect(status?.textContent).toContain(
            t('guests.selection.count', { count: 2 }),
        );
        expect(addButton().disabled).toBe(false);
        expect(
            Array.from(bar_.querySelectorAll('button')).some(
                (button) => button.textContent === t('guests.selection.clear'),
            ),
        ).toBe(true);
    });

    it('keeps the add button named when it falls back to an icon', async () => {
        await bar(['p1']);

        expect(addButton().querySelector('svg')).not.toBeNull();
        expect(addButton().textContent).toBe(t('guests.group.add'));
    });
});

describe('phone selection mode (task 26b)', () => {
    it('shows the checkboxes of the stacked list only while selecting, those of the table always', () => {
        const handlers = selection([]);
        const render = (selecting: boolean) =>
            mount(
                <PeopleTable
                    rows={[person({})]}
                    url={url}
                    selection={handlers}
                    selecting={selecting}
                />,
            );
        const inList = () =>
            document.querySelectorAll(
                '[data-test="guest-list"] [role="checkbox"]',
            ).length;
        const inTable = () =>
            document.querySelectorAll('table [role="checkbox"]').length;

        render(false);
        expect(inList()).toBe(0);
        expect(inTable()).toBeGreaterThan(0);
    });

    it('shows them in the list once selecting', () => {
        mount(
            <PeopleTable
                rows={[person({})]}
                url={url}
                selection={selection([])}
                selecting
            />,
        );

        expect(
            document.querySelectorAll(
                '[data-test="guest-list"] [role="checkbox"]',
            ).length,
        ).toBe(1);
    });
});
