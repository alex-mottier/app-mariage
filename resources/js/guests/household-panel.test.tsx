// @vitest-environment happy-dom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { HouseholdPanel, HouseholdPanelFooter } from './household-panel';
import { t } from './t';
import { householdPanelTitle } from './household-title';
import {
    click,
    lea,
    mount,
    setPage,
    type,
    unmount,
} from '@/shell/test-support';

const router = vi.hoisted(() => ({
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
}));

vi.mock('@inertiajs/react', async () => {
    const support = await import('@/shell/test-support');

    return {
        ...support.inertiaMock,
        router,
        useHttp: () => ({ post: vi.fn(), processing: false }),
    };
});

afterEach(async () => {
    vi.clearAllMocks();
    await unmount();
});

const martin: App.Domains.Guests.Public.Data.HouseholdData = {
    id: '0190aaaa-0000-7000-8000-000000000001',
    name: 'Famille Martin',
    email: 'martin@example.test',
    phone: null,
    address: 'Rue du Lac 4, 1800 Vevey',
    members: [
        {
            plusOneAllowed: false,
            plusOneName: null,
            plusOneOfName: null,
            id: '0190aaaa-0000-7000-8000-000000000002',
            firstName: 'Marie',
            lastName: 'Martin',
            kind: 'adult',
            email: null,
            phone: null,
            groups: [{ id: 'g1', name: 'Amis Tom' }],
        },
    ],
};

function open(
    household: typeof martin | null,
    canEdit = true,
    panel = `household:${household?.id ?? ''}`,
) {
    setPage(`/w/lea-marc/guests?panel=${panel}`, [lea], {
        household,
        canEdit,
        guests: {
            groupOptions: [
                { id: 'g1', name: 'Amis Tom' },
                { id: 'g2', name: 'Famille' },
            ],
        },
    });
}

function submit() {
    const form = document.querySelector<HTMLFormElement>(
        'form#household-form',
    )!;

    form.dispatchEvent(
        new Event('submit', { bubbles: true, cancelable: true }),
    );
}

const removeButton = () =>
    Array.from(document.querySelectorAll('button')).find(
        (button) => button.textContent === 'Retirer',
    ) ?? null;

const memberNames = () =>
    document.querySelectorAll('input[id^="member-"][id$="-first"]');

describe('householdPanelTitle', () => {
    it('names the sheet by its household once loaded, a new household otherwise', () => {
        expect(householdPanelTitle(null, {})).toBe('Nouveau foyer');
        expect(householdPanelTitle(martin.id, { household: martin })).toBe(
            'Famille Martin',
        );
        expect(householdPanelTitle('other', { household: martin })).toBe(
            'Foyer',
        );
        expect(householdPanelTitle(martin.id, undefined)).toBe('Foyer');
    });
});

describe('HouseholdPanel', () => {
    it('shows a loading state while the sheet of another household is still on the page', () => {
        open(null, true, `household:${martin.id}`);
        mount(<HouseholdPanel id={martin.id} />);

        expect(document.body.textContent).toContain('Chargement de la fiche');
        expect(document.querySelector('form')).toBeNull();
    });

    it('fills the form from the sheet, with its groups', () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);

        expect(
            document.querySelector<HTMLInputElement>('#household-name')!.value,
        ).toBe('Famille Martin');
        expect(
            document.querySelector<HTMLInputElement>('#household-email')!.value,
        ).toBe('martin@example.test');
        expect(
            document.querySelector<HTMLInputElement>('#member-0-first')!.value,
        ).toBe('Marie');
        expect(document.body.textContent).toContain('Amis Tom');
    });

    it('saves an existing household with PUT, keeping the member ids', () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);

        submit();

        expect(router.put).toHaveBeenCalledTimes(1);
        const [url, body] = router.put.mock.calls[0];

        expect(url).toBe(`/w/lea-marc/guests/households/${martin.id}`);
        expect(body.members[0].id).toBe(martin.members[0].id);
        expect(body.phone).toBeNull();
        expect(body.address).toBe('Rue du Lac 4, 1800 Vevey');
    });

    it('edits the postal address and clears it with an empty field', () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);

        const input =
            document.querySelector<HTMLInputElement>('#household-address')!;

        expect(input.value).toBe('Rue du Lac 4, 1800 Vevey');

        type(input, '  ');
        submit();

        expect(router.put.mock.calls[0][1].address).toBeNull();
    });

    it('creates a new household with POST from a blank form', () => {
        open(null, true, 'household');
        mount(<HouseholdPanel id={null} />);

        submit();

        expect(router.post).toHaveBeenCalledTimes(1);
        expect(router.post.mock.calls[0][0]).toBe(
            '/w/lea-marc/guests/households',
        );
        expect(router.post.mock.calls[0][1].members).toHaveLength(1);
    });

    it('offers the same group control to each new person, applied with the save', async () => {
        open(null, true, 'household');
        mount(<HouseholdPanel id={null} />);

        await vi.waitFor(() => {
            expect(
                document.querySelector('#member-0-groups-choice'),
            ).not.toBeNull();
        });

        expect(document.body.textContent).toContain(
            'Appliqués avec la personne',
        );
        submit();

        expect(router.post.mock.calls[0][1].members[0].group_ids).toEqual([]);
        expect(router.post.mock.calls[0][1].members[0].new_groups).toEqual([]);
    });

    it('sends no groups for a saved person (they act at once)', () => {
        open(martin, true);
        mount(<HouseholdPanel id={martin.id} />);
        submit();

        expect(router.put.mock.calls[0][1].members[0]).not.toHaveProperty(
            'group_ids',
        );
        expect(router.put.mock.calls[0][1].members[0]).not.toHaveProperty(
            'new_groups',
        );
    });

    it('adds a person, and removes one only when more than one remain', () => {
        open(null, true, 'household');
        mount(<HouseholdPanel id={null} />);

        expect(removeButton()).toBeNull();

        click(
            Array.from(document.querySelectorAll('button')).find(
                (button) => button.textContent === 'Ajouter une personne',
            )!,
        );

        expect(memberNames()).toHaveLength(2);

        click(removeButton()!);

        expect(memberNames()).toHaveLength(1);
    });

    it('is read-only without the edit permission: no field, no write', () => {
        open(martin, false);
        mount(<HouseholdPanel id={martin.id} />);

        expect(document.querySelector('input')).toBeNull();
        expect(document.body.textContent).toContain('martin@example.test');
        expect(document.body.textContent).toContain('Marie Martin');
    });

    it('offers no new household without the edit permission', () => {
        open(null, false, 'household');
        mount(<HouseholdPanel id={null} />);

        expect(document.querySelector('form')).toBeNull();
    });
});

describe('refusals shown on screen (m153)', () => {
    const alertText = () =>
        document.querySelector('[role="alert"]')?.textContent ?? '';

    it('shows the household error of a refused save, with a button that reloads the sheet', async () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);
        router.put.mockImplementation((_url, _body, options) =>
            options.onError({ household: 'Ce foyer a changé.' }),
        );

        await act(async () => submit());

        expect(alertText()).toContain('Ce foyer a changé.');
        expect(document.activeElement?.getAttribute('role')).toBe('alert');

        const name =
            document.querySelector<HTMLInputElement>('#household-name')!;
        await act(async () => {
            const reload = Array.from(document.querySelectorAll('button')).find(
                (button) => button.textContent === t('guests.panel.reload'),
            )!;
            reload.click();
        });

        expect(document.querySelector('[role="alert"]')).toBeNull();
        expect(name.value).toBe('Famille Martin');
    });

    it('shows the refusal to drop a person linked to an account', async () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);
        router.put.mockImplementation((_url, _body, options) =>
            options.onError({
                members: 'Cette personne est liée à un compte.',
            }),
        );

        await act(async () => submit());

        expect(alertText()).toContain('Cette personne est liée à un compte.');
    });

    it('shows the refusal to delete a household in the confirmation dialog', async () => {
        open(martin);
        mount(<HouseholdPanelFooter id={martin.id} />);
        router.delete.mockImplementation((_url, options) =>
            options.onError({
                household: 'Une personne est liée à un compte.',
            }),
        );

        await act(async () => {
            Array.from(document.querySelectorAll('button'))
                .find((button) => button.textContent?.includes('Supprimer'))!
                .click();
        });
        await act(async () => {
            Array.from(document.querySelectorAll('button'))
                .find((button) => button.textContent === 'Supprimer le foyer')!
                .click();
        });

        expect(alertText()).toContain('Une personne est liée à un compte.');
    });
});

describe('HouseholdPanelFooter', () => {
    it('offers save and delete for an existing household', () => {
        open(martin);
        mount(<HouseholdPanelFooter id={martin.id} />);

        const save = document.querySelector('button[type="submit"]')!;

        expect(save.textContent).toBe('Enregistrer');
        expect(save.getAttribute('form')).toBe('household-form');
        expect(document.body.textContent).toContain('Supprimer');
    });

    it('creates from the footer of a new household, without a delete button', () => {
        open(null, true, 'household');
        mount(<HouseholdPanelFooter id={null} />);

        expect(
            document.querySelector('button[type="submit"]')!.textContent,
        ).toBe('Créer le foyer');
        expect(document.body.textContent).not.toContain('Supprimer');
    });

    it('renders nothing without the edit permission', () => {
        open(martin, false);
        mount(<HouseholdPanelFooter id={martin.id} />);

        expect(document.querySelector('button')).toBeNull();
    });
});

describe('groups of each person (task 26b)', () => {
    const labelled = (label: string) =>
        document.querySelector<HTMLElement>(`[aria-label="${label}"]`);

    it('shows the groups inside the person block, not in a separate section', () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);

        const block = document.querySelector(
            `#person-groups-${martin.members[0].id}-title`,
        )!.parentElement!;

        expect(block.closest('fieldset')).not.toBeNull();
        expect(block.textContent).toContain('Amis Tom');
        expect(document.querySelector('#household-groups')).toBeNull();
        expect(document.body.textContent).toContain(
            t('guests.groups.immediate'),
        );
    });

    it('removes through the existing route, without submitting the person form', () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);

        click(labelled('Retirer Marie Martin du groupe Amis Tom')!);

        expect(router.delete).toHaveBeenCalledWith(
            `/w/lea-marc/guests/groups/g1/people/${martin.members[0].id}`,
            expect.objectContaining({ preserveScroll: true }),
        );
        expect(router.put).not.toHaveBeenCalled();
        expect(router.post).not.toHaveBeenCalled();
    });

    it('uses no nested form and only non-submit buttons inside the group block', () => {
        open(martin);
        mount(<HouseholdPanel id={martin.id} />);

        expect(document.querySelectorAll('form form').length).toBe(0);

        const block = document.querySelector(
            `#person-groups-${martin.members[0].id}-title`,
        )!.parentElement!;

        for (const button of block.querySelectorAll('button')) {
            expect(button.getAttribute('type')).toBe('button');
        }
    });

    it('offers a named add field for each saved person', () => {
        open({
            ...martin,
            members: [{ ...martin.members[0], groups: [] }],
        });
        mount(<HouseholdPanel id={martin.id} />);

        expect(
            document.querySelector(
                '#person-groups-' + martin.members[0].id + '-choice',
            ),
        ).not.toBeNull();
        expect(router.post).not.toHaveBeenCalled();
    });

    it('offers no immediate group control for a person not saved yet', () => {
        open(null, true, 'household');
        mount(<HouseholdPanel id={null} />);

        expect(document.querySelector('[id^="person-groups-"]')).toBeNull();
    });

    it('hides every group control without guests.edit', () => {
        open(martin, false);
        mount(<HouseholdPanel id={martin.id} />);

        expect(labelled('Retirer Marie Martin du groupe Amis Tom')).toBeNull();
        expect(document.querySelector('[id^="person-groups-"]')).toBeNull();
    });
});
