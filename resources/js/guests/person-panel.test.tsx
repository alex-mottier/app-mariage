// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { PersonPanel, PersonPanelFooter } from './person-panel';
import { personPanelTitle } from './person-title';
import {
    click,
    lea,
    mount,
    setPage,
    unmount,
    waitFor,
} from '@/shell/test-support';

const router = vi.hoisted(() => ({
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return { ...support.inertiaMock, router };
});

afterEach(async () => {
    vi.clearAllMocks();
    await unmount();
});

const marie: App.Domains.Guests.Public.Data.PersonData = {
    plusOneAllowed: false,
    plusOneName: null,
    plusOneOfName: null,
    id: '0190aaaa-0000-7000-8000-000000000002',
    firstName: 'Marie',
    lastName: 'Martin',
    kind: 'adult',
    email: 'marie@example.test',
    phone: null,
    householdId: '0190aaaa-0000-7000-8000-000000000001',
    householdName: 'Famille Martin',
    groups: [{ id: 'g1', name: 'Amis Tom' }],
};

const households = [
    { id: marie.householdId!, name: 'Famille Martin' },
    { id: '0190aaaa-0000-7000-8000-000000000009', name: 'Famille Roux' },
];

function open(
    person: typeof marie | null,
    canEdit = true,
    panel = `person:${person?.id ?? ''}`,
) {
    setPage(`/w/lea-marc/guests?panel=${panel}`, [lea], {
        person,
        personEvents: null,
        canEdit,
        guests: {
            groupOptions: [{ id: 'g1', name: 'Amis Tom' }],
            householdOptions: households,
        },
    });
}

function submit() {
    document
        .querySelector<HTMLFormElement>('form#person-form')!
        .dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true }),
        );
}

const input = (id: string) => document.querySelector<HTMLInputElement>(id)!;

describe('personPanelTitle', () => {
    it('names the sheet by the person once loaded, a new guest otherwise', () => {
        expect(personPanelTitle(null, {})).toBe('Nouvel invité');
        expect(personPanelTitle(marie.id, { person: marie })).toBe(
            'Marie Martin',
        );
        expect(personPanelTitle('other', { person: marie })).toBe('Invité');
        expect(personPanelTitle(marie.id, undefined)).toBe('Invité');
    });
});

describe('PersonPanel plus-one', () => {
    it('sends the checked allowance with Enregistrer', async () => {
        open({ ...marie, plusOneAllowed: true });
        mount(<PersonPanel id={marie.id} />);
        await waitFor(() =>
            expect(document.querySelector('#person-plus-one')).not.toBeNull(),
        );

        expect(input('#person-plus-one').getAttribute('aria-checked')).toBe(
            'true',
        );

        click(document.querySelector('#person-plus-one')!);
        submit();

        expect(router.put.mock.calls[0][1]).toMatchObject({
            plus_one_allowed: false,
        });
    });

    it('sends the allowance of a new guest', async () => {
        open(null, true, 'person');
        mount(<PersonPanel id={null} />);
        await waitFor(() =>
            expect(document.querySelector('#person-plus-one')).not.toBeNull(),
        );

        click(document.querySelector('#person-plus-one')!);
        submit();

        expect(router.post.mock.calls[0][1]).toMatchObject({
            plus_one_allowed: true,
        });
    });

    it('locks the box while the plus-one exists, and names it', async () => {
        open({ ...marie, plusOneAllowed: true, plusOneName: 'Paul Durand' });
        mount(<PersonPanel id={marie.id} />);
        await waitFor(() =>
            expect(document.querySelector('#person-plus-one')).not.toBeNull(),
        );

        expect(
            document
                .querySelector('#person-plus-one')!
                .hasAttribute('disabled'),
        ).toBe(true);
        expect(document.body.textContent).toContain('Paul Durand');
    });

    it('shows a plus-one as such, without a box and without sending an allowance', () => {
        open({ ...marie, plusOneOfName: 'Léo' });
        mount(<PersonPanel id={marie.id} />);

        expect(document.querySelector('#person-plus-one')).toBeNull();
        expect(document.body.textContent).toContain('+1 de Léo');

        submit();

        expect(router.put.mock.calls[0][1]).not.toHaveProperty(
            'plus_one_allowed',
        );
    });
});

describe('PersonPanel', () => {
    it('shows a loading state while the sheet of another person is still on the page', () => {
        open(null, true, `person:${marie.id}`);
        mount(<PersonPanel id={marie.id} />);

        expect(document.body.textContent).toContain('Chargement de la fiche');
        expect(document.querySelector('form')).toBeNull();
    });

    it('fills the form from the sheet, with groups and a link to the household', () => {
        open(marie);
        mount(<PersonPanel id={marie.id} />);

        expect(input('#person-first').value).toBe('Marie');
        expect(input('#person-last').value).toBe('Martin');
        expect(input('#person-email').value).toBe('marie@example.test');
        expect(document.body.textContent).toContain('Amis Tom');

        const link = document.querySelector<HTMLAnchorElement>(
            'a[href*="panel=household"]',
        )!;

        expect(link.textContent).toBe('Voir le foyer');
        expect(link.getAttribute('href')).toContain(
            `panel=household%3A${marie.householdId}`,
        );
        expect(document.querySelector('#person-attach')).toBeNull();
    });

    it('saves an existing person with PUT, never sending a household', () => {
        open(marie);
        mount(<PersonPanel id={marie.id} />);

        submit();

        const [url, body] = router.put.mock.calls[0];

        expect(url).toBe(`/w/lea-marc/guests/people/${marie.id}`);
        expect(body).toEqual({
            first_name: 'Marie',
            last_name: 'Martin',
            kind: 'adult',
            email: 'marie@example.test',
            phone: null,
            plus_one_allowed: false,
        });
    });

    it('adds a new guest with POST and no household: the server creates one', () => {
        open(null, true, 'person');
        mount(<PersonPanel id={null} />);

        expect(document.body.textContent).toContain('Un foyer est créé');

        const first = input('#person-first');
        const setter = Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!;

        setter.call(first, 'Léa');
        first.dispatchEvent(new Event('input', { bubbles: true }));
        submit();

        const [url, body] = router.post.mock.calls[0];

        expect(url).toBe('/w/lea-marc/guests/people');
        expect(body.first_name).toBe('Léa');
        expect(body).not.toHaveProperty('household_id');
    });

    it('offers the same group control as the sheet, applied with the save', async () => {
        open(null, true, 'person');
        mount(<PersonPanel id={null} />);

        await vi.waitFor(() => {
            expect(
                document.querySelector('#person-groups-choice'),
            ).not.toBeNull();
        });

        expect(document.body.textContent).toContain(
            'Appliqués avec la personne',
        );
        expect(document.body.textContent).toContain('Aucun groupe');
        expect(router.post).not.toHaveBeenCalled();

        const first = input('#person-first');
        const setter = Object.getOwnPropertyDescriptor(
            HTMLInputElement.prototype,
            'value',
        )!.set!;

        setter.call(first, 'Léa');
        first.dispatchEvent(new Event('input', { bubbles: true }));
        submit();

        expect(router.post.mock.calls[0][1].group_ids).toEqual([]);
        expect(router.post.mock.calls[0][1].new_groups).toEqual([]);
    });

    it('offers to attach the new guest to an existing household of the wedding', () => {
        open(null, true, 'person');
        mount(<PersonPanel id={null} />);

        expect(document.querySelector('#person-household-id')).toBeNull();

        click(document.querySelector('#person-attach')!);

        expect(document.querySelector('#person-household-id')).not.toBeNull();
        expect(document.body.textContent).not.toContain('Un foyer est créé');
    });

    it('is read-only without the edit permission: no field, no write, groups listed', () => {
        open(marie, false);
        mount(<PersonPanel id={marie.id} />);

        expect(document.querySelector('input')).toBeNull();
        expect(document.body.textContent).toContain('marie@example.test');
        expect(document.body.textContent).toContain('Amis Tom');
        expect(document.body.textContent).toContain('Famille Martin');
    });

    it('offers no new guest without the edit permission', () => {
        open(null, false, 'person');
        mount(<PersonPanel id={null} />);

        expect(document.querySelector('form')).toBeNull();
    });
});

describe('PersonPanelFooter', () => {
    it('saves an existing sheet', () => {
        open(marie);
        mount(<PersonPanelFooter id={marie.id} />);

        const save = document.querySelector('button[type="submit"]')!;

        expect(save.textContent).toBe('Enregistrer');
        expect(save.getAttribute('form')).toBe('person-form');
    });

    it('adds a new guest from a blank sheet', () => {
        open(null, true, 'person');
        mount(<PersonPanelFooter id={null} />);

        expect(
            document.querySelector('button[type="submit"]')!.textContent,
        ).toBe('Ajouter l’invité');
    });

    it('renders nothing without the edit permission', () => {
        open(marie, false);
        mount(<PersonPanelFooter id={marie.id} />);

        expect(document.querySelector('button')).toBeNull();
    });
});
