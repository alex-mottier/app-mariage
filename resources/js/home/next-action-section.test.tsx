// @vitest-environment happy-dom
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { click, mount, unmountNow } from '@/shell/test-support';
import { NextActionSection } from './next-action-section';

vi.mock('@inertiajs/react', () =>
    import('@/shell/test-support').then((m) => m.inertiaMock),
);

type Key = App.Domains.Home.Public.Data.NextActionKey;

const all: Key[] = ['partnerNames', 'weddingDate', 'inviteCoOrganizer'];
const today = new Date(2026, 11, 7);

function show(actions: Key[] = all, calmText = 'Prochain jalon.') {
    return mount(
        <NextActionSection
            actions={actions}
            slug="lea-marc"
            today={today}
            calmText={calmText}
        />,
    );
}

const text = () => document.body.textContent ?? '';
const button = (name: string) =>
    [...document.querySelectorAll('button')].find(
        (b) => b.textContent === name,
    )!;

beforeEach(() => localStorage.clear());
afterEach(unmountNow);

describe('NextActionSection', () => {
    it('shows one action with its reason and its rank, never a button without a destination', () => {
        show();

        expect(
            document.querySelectorAll('[data-test="next-action"]'),
        ).toHaveLength(1);
        expect(text()).toContain('Ajouter vos prénoms');
        expect(text()).toContain(
            'Pourquoi maintenant : sans prénoms, le mariage s’appelle encore « lea-marc » partout.',
        );
        expect(text()).toContain('1 sur 3');
        expect(text()).toContain('Cette étape arrivera bientôt');
        expect(document.querySelectorAll('a')).toHaveLength(0);
        expect(button('Plus tard')).toBeDefined();
        // Comme la maquette : un bouton avec un chevron, pas un texte nu.
        expect(button('Plus tard').querySelector('svg')).not.toBeNull();
    });

    it('moves to the next action on « Plus tard », announces it and puts the focus back on the heading', () => {
        show();

        click(button('Plus tard'));

        expect(text()).toContain('Fixer la date du mariage');
        expect(text()).toContain('2 sur 3');
        expect(text()).not.toContain('Ajouter vos prénoms');
        expect(document.querySelector('[role="status"]')?.textContent).toBe(
            'Reporté à demain. Prochaine action : Fixer la date du mariage.',
        );
        expect(document.activeElement?.id).toBe('home-next');
    });

    it('remembers the deferral for the day and offers to see the actions again', () => {
        const { container } = show(['partnerNames']);
        click(button('Plus tard'));

        expect(text()).toContain('Tout est reporté à demain');
        expect(text()).toContain('Une action vous attend');
        expect(
            document.querySelector('[role="status"]')?.textContent,
        ).toContain('Plus rien d’autre');

        unmountNow();
        show(['partnerNames']);
        expect(text()).toContain('Tout est reporté à demain');

        click(button('Revoir les actions'));
        expect(text()).toContain('Ajouter vos prénoms');
        expect(container).toBeDefined();
    });

    it('does not show the rank when there is a single action', () => {
        show(['weddingDate']);

        expect(text()).not.toContain('1 sur 1');
    });

    it('shows a calm message with the next real milestone when nothing is left', () => {
        show([], 'Prochain jalon : le jour J, le 13 juin.');

        expect(
            document.querySelector('[data-test="next-action-calm"]'),
        ).not.toBeNull();
        expect(text()).toContain('Rien d’urgent aujourd’hui');
        expect(text()).toContain('Prochain jalon : le jour J, le 13 juin.');
        expect(document.querySelectorAll('button')).toHaveLength(0);
    });

    it('still works when the browser refuses its storage', () => {
        const spy = vi
            .spyOn(window, 'localStorage', 'get')
            .mockImplementation(() => {
                throw new Error('denied');
            });
        show();

        click(button('Plus tard'));

        expect(text()).toContain('Fixer la date du mariage');
        spy.mockRestore();
    });
});
