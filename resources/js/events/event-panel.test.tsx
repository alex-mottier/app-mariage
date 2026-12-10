// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { EventPanel, EventPanelFooter } from './event-panel';
import { eventPanelTitle } from './event-title';
import WeddingEvents from '@/pages/wedding/events';
import { panels } from '@/shell/panels';
import { click, lea, mount, setPage, unmount } from '@/shell/test-support';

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

const mariage: App.Domains.Core.Public.Data.EventData = {
    id: '0190aaaa-0000-7000-8000-000000000001',
    name: 'Cérémonie',
    venue: 'Église Saint-Martin',
    address: 'Rue du Lac 4, 1800 Vevey',
    startsAt: '2027-06-12T15:00',
    endsAt: '2027-06-12T16:30',
    rsvpEnabled: true,
    mapUrl: 'https://www.openstreetmap.org/search?query=Rue%20du%20Lac',
};

function open(event: typeof mariage | null, panel?: string) {
    setPage(
        `/w/lea-marc/events?panel=${panel ?? `event:${event?.id}`}`,
        [lea],
        {
            event,
            events: { events: event === null ? [] : [event] },
            invitations: { events: [], groups: [], invited: {} },
        },
    );
}

const submit = () =>
    document
        .querySelector<HTMLFormElement>('form#event-form')!
        .dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true }),
        );

describe('eventPanelTitle', () => {
    it('names the sheet by its event once loaded, a new event otherwise', () => {
        expect(eventPanelTitle(null, {})).toBe('Nouvel événement');
        expect(eventPanelTitle(mariage.id, { event: mariage })).toBe(
            'Cérémonie',
        );
        expect(eventPanelTitle('other', { event: mariage })).toBe('Événement');
    });

    it('is registered in the panel registry', () => {
        expect(panels.event).toBeDefined();
        expect(panels.event.title(null, {})).toBe('Nouvel événement');
    });
});

describe('EventPanel', () => {
    it('fills the form from the sheet', () => {
        open(mariage);
        mount(<EventPanel id={mariage.id} />);

        expect(
            document.querySelector<HTMLInputElement>('#event-name')!.value,
        ).toBe('Cérémonie');
        expect(
            document.querySelector<HTMLInputElement>('#event-starts')!.value,
        ).toBe('2027-06-12T15:00');
        expect(
            document.querySelector<HTMLInputElement>('#event-address')!.value,
        ).toBe('Rue du Lac 4, 1800 Vevey');
    });

    it('saves an existing event with PUT and creates a new one with POST', () => {
        open(mariage);
        mount(<EventPanel id={mariage.id} />);
        submit();

        expect(router.put.mock.calls[0][0]).toBe(
            `/w/lea-marc/events/${mariage.id}`,
        );
        expect(router.put.mock.calls[0][1]).toMatchObject({
            name: 'Cérémonie',
            rsvp_enabled: true,
        });
    });

    it('creates a new event from a blank form', async () => {
        open(null, 'event');
        mount(<EventPanel id={null} />);
        submit();

        expect(router.post.mock.calls[0][0]).toBe('/w/lea-marc/events');
        expect(router.post.mock.calls[0][1]).toMatchObject({
            name: '',
            starts_at: null,
            rsvp_enabled: true,
        });
    });

    it('shows a loading state while the sheet of another event is on the page', () => {
        open(null, `event:${mariage.id}`);
        mount(<EventPanel id={mariage.id} />);

        expect(document.body.textContent).toContain('Chargement');
        expect(document.querySelector('form')).toBeNull();
    });

    it('closes the replies with the checkbox', () => {
        open(mariage);
        mount(<EventPanel id={mariage.id} />);
        click(document.querySelector('#event-rsvp')!);
        submit();

        expect(router.put.mock.calls[0][1].rsvp_enabled).toBe(false);
    });

    it('offers delete and save for an existing event, create for a new one', () => {
        open(mariage);
        mount(<EventPanelFooter id={mariage.id} />);

        expect(document.body.textContent).toContain('Supprimer');
        expect(document.body.textContent).toContain('Enregistrer');
    });
});

describe('map: a plain OpenStreetMap link, no third-party call (conformité C)', () => {
    it('links to OpenStreetMap in a new tab, without embedding anything', () => {
        open(mariage);
        mount(<EventPanel id={mariage.id} />);

        const link = document.querySelector<HTMLAnchorElement>(
            'a[href^="https://www.openstreetmap.org/"]',
        );

        expect(link).not.toBeNull();
        expect(link!.target).toBe('_blank');
        expect(link!.rel).toContain('noopener');
        expect(
            document.querySelectorAll('iframe, img, script, object, embed'),
        ).toHaveLength(0);
    });

    it('shows no link without a place', () => {
        open({ ...mariage, mapUrl: null });
        mount(<EventPanel id={mariage.id} />);

        expect(document.querySelector('a')).toBeNull();
    });
});

describe('events page', () => {
    it('proposes the moments when there is no event, and creates the chosen ones in one request', () => {
        setPage('/w/lea-marc/events', [lea], {
            event: null,
            invitations: { events: [], groups: [], invited: {} },
            events: { events: [] },
        });
        mount(<WeddingEvents />);

        const create = [...document.querySelectorAll('button')].find(
            (button) =>
                button.textContent === 'Choisissez au moins un événement',
        )!;

        expect(create.disabled).toBe(true);

        const chip = (name: string) =>
            [
                ...document.querySelectorAll<HTMLButtonElement>(
                    'button[aria-pressed]',
                ),
            ].find((button) => button.textContent === name)!;

        click(chip('Civil'));
        click(chip('Repas'));

        const createMany = [...document.querySelectorAll('button')].find(
            (button) => button.textContent === 'Créer ces 2 événements',
        )!;

        click(createMany);

        expect(router.post).toHaveBeenCalledWith(
            '/w/lea-marc/events/batch',
            { names: ['Civil', 'Repas'] },
            expect.any(Object),
        );
    });

    it('lists the events, each opening its panel, with the replies closed flagged', () => {
        setPage('/w/lea-marc/events', [lea], {
            event: null,
            invitations: { events: [], groups: [], invited: {} },
            events: {
                events: [
                    mariage,
                    {
                        ...mariage,
                        id: '0190aaaa-0000-7000-8000-000000000002',
                        name: 'Brunch',
                        startsAt: null,
                        venue: null,
                        rsvpEnabled: false,
                    },
                ],
            },
        });
        mount(<WeddingEvents />);

        const hrefs = [...document.querySelectorAll('li a')].map((a) =>
            a.getAttribute('href'),
        );

        expect(hrefs).toContain(
            `/w/lea-marc/events?panel=event%3A${mariage.id}`,
        );
        expect(document.body.textContent).toContain('Église Saint-Martin');
        expect(document.body.textContent).toContain('Heure et lieu à préciser');
        expect(document.body.textContent).toContain('Réponses fermées');
        expect(document.body.textContent).toContain('Ajouter un événement');
    });
});
