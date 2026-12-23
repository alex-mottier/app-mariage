// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    MappingStep,
    ProgressStep,
    ResultStep,
    UploadStep,
} from './import-steps';
import { click, mount, unmount } from '@/shell/test-support';

const router = vi.hoisted(() => ({
    post: vi.fn(),
    delete: vi.fn(),
    reload: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return { ...support.inertiaMock, router };
});

afterEach(async () => {
    vi.restoreAllMocks();
    vi.clearAllMocks();
    await unmount();
});

type Import = App.Domains.Guests.Public.Data.GuestImportData;

const staged: Import = {
    id: '0190aaaa-0000-7000-8000-000000000009',
    status: 'staged',
    rowCount: 151,
    hasHeader: true,
    headers: ['Prénom', 'Nom', 'Foyer'],
    preview: [
        ['Marie', 'Martin', 'Famille Martin'],
        ['Paul', 'Martin', 'Famille Martin'],
    ],
    mapping: {
        firstName: 0,
        lastName: 1,
        household: 2,
        kind: null,
        email: null,
        phone: null,
        address: null,
    },
    householdsCreated: 0,
    peopleCreated: 0,
    rowsSkipped: 0,
    problems: [],
    failureReason: null,
};

const done: Import = {
    ...staged,
    status: 'done',
    headers: [],
    preview: [],
    householdsCreated: 2,
    peopleCreated: 5,
    rowsSkipped: 2,
    problems: [
        { row: 4, reason: 'unsafe_cell' },
        { row: 9, reason: 'email_invalid' },
    ],
};

describe('upload step', () => {
    it('states the limits and offers a file and a paste, both disabled until filled', () => {
        mount(
            <UploadStep
                slug="lea-marc"
                page={{
                    maxBytes: 2_097_152,
                    maxRows: 2000,
                    remainingSlots: 1850,
                    current: null,
                }}
            />,
        );

        const text = document.body.textContent ?? '';
        const buttons = [
            ...document.querySelectorAll<HTMLButtonElement>(
                'button[type="submit"]',
            ),
        ];

        expect(text).toContain('2000 lignes');
        expect(text).toContain('2 Mo');
        expect(text).toContain('1850 personnes');
        expect(document.querySelector('input[type="file"]')).not.toBeNull();
        expect(document.querySelector('textarea')).not.toBeNull();
        expect(buttons).toHaveLength(2);
        expect(buttons.every((button) => button.disabled)).toBe(true);
    });
});

describe('mapping step', () => {
    it('shows the proposed mapping, the preview and the number of rows to import', () => {
        mount(<MappingStep current={staged} slug="lea-marc" />);

        const submit = document.querySelector<HTMLButtonElement>(
            'button[type="submit"]',
        )!;
        const headers = [...document.querySelectorAll('thead th')].map(
            (th) => th.textContent,
        );

        expect(submit.textContent).toBe('Importer 150 lignes');
        expect(submit.disabled).toBe(false);
        expect(headers).toEqual([
            'Colonne A · Prénom',
            'Colonne B · Nom',
            'Colonne C · Foyer',
        ]);
        expect(document.querySelectorAll('tbody tr')).toHaveLength(2);
        expect(document.body.textContent).toContain('Famille Martin');
        expect(
            document.querySelectorAll('button[role="combobox"]'),
        ).toHaveLength(7);
    });

    it('sends the mapping to the server, with the header choice', () => {
        mount(<MappingStep current={staged} slug="lea-marc" />);

        document
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );

        expect(router.post).toHaveBeenCalledWith(
            '/w/lea-marc/guests/import/0190aaaa-0000-7000-8000-000000000009',
            {
                has_header: true,
                mapping: {
                    first_name: 0,
                    last_name: 1,
                    household: 2,
                    kind: null,
                    email: null,
                    phone: null,
                    address: null,
                },
            },
            expect.any(Object),
        );
    });

    it('cannot start without a first name column', () => {
        mount(
            <MappingStep
                slug="lea-marc"
                current={{
                    ...staged,
                    mapping: { ...staged.mapping, firstName: null },
                }}
            />,
        );

        const submit = document.querySelector<HTMLButtonElement>(
            'button[type="submit"]',
        )!;
        document
            .querySelector('form')!
            .dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );

        expect(submit.disabled).toBe(true);
        expect(router.post).not.toHaveBeenCalled();
    });

    it('abandons the import', () => {
        mount(<MappingStep current={staged} slug="lea-marc" />);

        click(
            [...document.querySelectorAll('button')].find(
                (button) => button.textContent === 'Annuler l’import',
            )!,
        );

        expect(router.delete).toHaveBeenCalledWith(
            '/w/lea-marc/guests/import/0190aaaa-0000-7000-8000-000000000009',
        );
    });
});

describe('progress step', () => {
    it('rereads the import state on a timer, and stops when it is left', async () => {
        const set = vi.spyOn(window, 'setInterval');
        const clear = vi.spyOn(window, 'clearInterval');
        mount(<ProgressStep />);

        expect(document.querySelector('[role="status"]')).not.toBeNull();
        expect(set).toHaveBeenCalledWith(expect.any(Function), 1500);

        (set.mock.calls[0][0] as () => void)();
        expect(router.reload).toHaveBeenCalledWith({ only: ['importPage'] });

        await unmount();
        expect(clear).toHaveBeenCalled();
    });
});

describe('result step', () => {
    it('summarises what was added and lists the skipped rows by number and reason', () => {
        mount(<ResultStep current={done} slug="lea-marc" />);

        const text = document.body.textContent ?? '';

        expect(text).toContain('Import terminé');
        expect(text).toContain('5 invités ajoutés dans 2 foyers.');
        expect(text).toContain('2 lignes n’ont pas pu être importées.');
        expect(document.querySelectorAll('tbody tr')).toHaveLength(2);
        expect(text).toContain('pourrait s’exécuter comme une formule');
        expect(document.querySelector('a')?.getAttribute('href')).toBe(
            '/w/lea-marc/guests',
        );
    });

    it('says that nothing was added when the import failed', () => {
        mount(
            <ResultStep
                slug="lea-marc"
                current={{
                    ...done,
                    status: 'failed',
                    failureReason: 'limit_reached',
                    peopleCreated: 0,
                    problems: [],
                }}
            />,
        );

        expect(document.body.textContent).toContain('L’import n’a rien ajouté');
        expect(document.body.textContent).toContain('rien n’a été ajouté');
    });
});
