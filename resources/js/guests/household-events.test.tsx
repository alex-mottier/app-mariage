// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    HouseholdEventsSection,
    PersonEventsSection,
    statusOf,
} from './household-events';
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

const marie = '0190aaaa-0000-7000-8000-000000000002';
const leo = '0190aaaa-0000-7000-8000-000000000003';
const ceremony = '0190bbbb-0000-7000-8000-000000000001';
const dinner = '0190bbbb-0000-7000-8000-000000000002';

const household: App.Domains.Guests.Public.Data.HouseholdData = {
    id: '0190aaaa-0000-7000-8000-000000000001',
    name: 'Famille Martin',
    email: null,
    phone: null,
    address: null,
    members: [
        {
            plusOneAllowed: false,
            plusOneName: null,
            plusOneOfName: null,
            id: marie,
            firstName: 'Marie',
            lastName: 'Martin',
            kind: 'adult',
            email: null,
            phone: null,
            groups: [],
        },
        {
            plusOneAllowed: false,
            plusOneName: null,
            plusOneOfName: null,
            id: leo,
            firstName: 'Léo',
            lastName: 'Martin',
            kind: 'child',
            email: null,
            phone: null,
            groups: [],
        },
    ],
};

const event = (id: string, name: string, startsAt: string | null) => ({
    id,
    name,
    venue: null,
    address: null,
    startsAt,
    endsAt: null,
    rsvpEnabled: true,
    mapUrl: null,
});

const data: App.Domains.Guests.Public.Data.HouseholdEventsData = {
    events: [
        event(ceremony, 'Cérémonie', '2027-06-12T15:00'),
        event(dinner, 'Dîner', null),
    ],
    // Marie : cérémonie par son groupe et dîner par exception ; Léo : cérémonie par son groupe, dîner refusé par exception.
    eventIdsByPerson: { [marie]: [ceremony, dinner], [leo]: [ceremony] },
    exceptions: [
        { personId: marie, eventId: dinner, invited: true },
        { personId: leo, eventId: dinner, invited: false },
    ],
};

function open(householdEvents: typeof data | null) {
    setPage('/w/lea-marc/guests?panel=household:1', [lea], {
        household,
        householdEvents,
    });
    mount(<HouseholdEventsSection household={household} />);
}

const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find(
        (candidate) => candidate.getAttribute('aria-label') === label,
    ) ?? null;

describe('statusOf', () => {
    it('tells the group from the exception, and an exception wins in the label', () => {
        expect(statusOf(data, marie, ceremony)).toBe('invited');
        expect(statusOf(data, marie, dinner)).toBe('exceptionInvited');
        expect(statusOf(data, leo, dinner)).toBe('exceptionNotInvited');
        expect(statusOf({ ...data, exceptions: [] }, leo, dinner)).toBe(
            'notInvited',
        );
    });
});

describe('HouseholdEventsSection', () => {
    it('renders nothing without the events permission (null prop)', () => {
        open(null);

        expect(document.body.textContent).toBe('');
    });

    it('lists each person with the status of each event, and names every button', () => {
        open(data);

        expect(document.querySelector('h3')!.textContent).toBe('Événements');
        expect(
            document.querySelectorAll('[role="group"][aria-label$="Martin"]'),
        ).toHaveLength(2);
        expect(document.body.textContent).toContain('Invité en plus');
        expect(document.body.textContent).toContain(
            'Pas invité, par exception',
        );
        expect(document.body.textContent).toContain('Son groupe : invité');
        expect(document.body.textContent).toContain('Son groupe : pas invité');
        expect(
            button('Annuler l’exception de Marie pour Dîner : retirer'),
        ).not.toBeNull();
        expect(document.body.textContent).toContain(
            'Annuler l’exception (réinviter)',
        );
        expect(document.body.textContent).toContain(
            'Annuler l’exception (retirer)',
        );
        expect(document.body.textContent).toContain('12 juin 2027 à 15:00');
        expect(button('Ne pas inviter Marie à Cérémonie')).not.toBeNull();
        expect(
            button('Annuler l’exception de Léo pour Dîner : réinviter'),
        ).not.toBeNull();
    });

    it('does not invite or write anything before a click', () => {
        open(data);

        expect(router.put).not.toHaveBeenCalled();
        expect(router.delete).not.toHaveBeenCalled();
    });

    it('posts a negative exception for a person who follows her group', () => {
        open(data);
        click(button('Ne pas inviter Marie à Cérémonie')!);

        const [url, body] = router.put.mock.calls[0];

        expect(url).toBe(`/w/lea-marc/events/${ceremony}/people/${marie}`);
        expect(body).toEqual({ household: household.id, invited: false });
    });

    it('posts a positive exception for a person who is not invited', () => {
        open({
            ...data,
            eventIdsByPerson: { [marie]: [ceremony], [leo]: [ceremony] },
            exceptions: [],
        });
        click(button('Inviter Léo à Dîner')!);

        const [url, body] = router.put.mock.calls[0];

        expect(url).toBe(`/w/lea-marc/events/${dinner}/people/${leo}`);
        expect(body).toEqual({ household: household.id, invited: true });
    });

    it('clears an exception with DELETE', () => {
        open(data);
        click(button('Annuler l’exception de Léo pour Dîner : réinviter')!);

        const [url, options] = router.delete.mock.calls[0];

        expect(url).toBe(`/w/lea-marc/events/${dinner}/people/${leo}`);
        expect(options.data).toEqual({ household: household.id });
    });

    it('says so when the wedding has no event yet', () => {
        open({ events: [], eventIdsByPerson: {}, exceptions: [] });

        expect(document.body.textContent).toContain('Aucun événement');
        expect(document.querySelector('button')).toBeNull();
    });
});

describe('PersonEventsSection', () => {
    const person: App.Domains.Guests.Public.Data.PersonData = {
        plusOneAllowed: false,
        plusOneName: null,
        plusOneOfName: null,
        id: marie,
        firstName: 'Marie',
        lastName: 'Martin',
        kind: 'adult',
        email: null,
        phone: null,
        householdId: household.id,
        householdName: household.name,
        groups: [],
    };
    const own: typeof data = {
        events: data.events,
        eventIdsByPerson: { [marie]: [ceremony, dinner] },
        exceptions: [{ personId: marie, eventId: dinner, invited: true }],
    };

    function openPerson(personEvents: typeof data | null) {
        setPage('/w/lea-marc/guests?panel=person:1', [lea], {
            person,
            personEvents,
        });
        mount(<PersonEventsSection person={person} />);
    }

    it('renders nothing without events (null prop)', () => {
        openPerson(null);

        expect(document.body.textContent).toBe('');
    });

    it('lists only this person, and goes back to her sheet after a write', () => {
        openPerson(own);

        expect(
            document.querySelectorAll('[role="group"][aria-label$="Martin"]'),
        ).toHaveLength(1);

        click(button('Ne pas inviter Marie à Cérémonie')!);
        expect(router.put.mock.calls[0][0]).toBe(
            `/w/lea-marc/events/${ceremony}/people/${marie}`,
        );
        expect(router.put.mock.calls[0][1]).toEqual({
            person_panel: true,
            invited: false,
        });

        click(button('Annuler l’exception de Marie pour Dîner : retirer')!);
        expect(router.delete.mock.calls[0][1].data).toEqual({
            person_panel: true,
        });
    });
});
