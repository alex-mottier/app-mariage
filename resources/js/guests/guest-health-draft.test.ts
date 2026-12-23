import { describe, expect, it } from 'vite-plus/test';
import {
    emptyHealth,
    healthEntries,
    healthProblems,
    needsOnBehalf,
    noReferentForChild,
    withoutSaved,
    touchedPeople,
    type HealthState,
} from '@/guest/health-draft';

type Form = App.Domains.Guests.Public.Data.HouseholdRsvpData;

const people = [
    {
        id: 'p1',
        firstName: 'Anouk',
        isChild: false,
        answers: [],
        hasAllergies: false,
    },
    {
        id: 'p2',
        firstName: 'Benoît',
        isChild: false,
        answers: [],
        hasAllergies: true,
    },
] as Form['people'];
const health = {
    allergies: { id: 't1', version: 1, body: 'Accord allergies' },
    onBehalf: { id: 't2', version: 1, body: 'Accord pour les autres' },
    enteredById: 'p1',
};
const state = (patch: Partial<HealthState>): HealthState => ({
    ...emptyHealth,
    ...patch,
});

describe('health draft', () => {
    it('sends nothing while the fields are empty, even when a value is already saved', () => {
        expect(touchedPeople(people, emptyHealth)).toEqual([]);
        expect(healthEntries(people, health, emptyHealth)).toEqual([]);
    });

    it('sends the text with the texts shown and no on-behalf for the person who writes', () => {
        const s = state({
            drafts: { p1: { text: ' Gluten ', clear: false } },
            consent: true,
        });

        expect(healthEntries(people, health, s)).toEqual([
            {
                personId: 'p1',
                allergies: 'Gluten',
                consent: true,
                consentTextId: 't1',
            },
        ]);
        expect(needsOnBehalf(people, health, s)).toBe(false);
    });

    it('adds the on-behalf consent for another member, and clears with null', () => {
        const s = state({
            drafts: {
                p1: { text: '', clear: false },
                p2: { text: 'Lactose', clear: false },
            },
            consent: true,
            onBehalf: true,
        });

        expect(healthEntries(people, health, s)).toEqual([
            {
                personId: 'p2',
                allergies: 'Lactose',
                consent: true,
                consentTextId: 't1',
                onBehalfConsent: true,
                onBehalfTextId: 't2',
            },
        ]);
        expect(
            healthEntries(
                people,
                health,
                state({ drafts: { p2: { text: '', clear: true } } }),
            ),
        ).toEqual([{ personId: 'p2', allergies: null }]);
        // Rien à effacer chez qui n’a rien de renseigné.
        expect(
            touchedPeople(
                people,
                state({ drafts: { p1: { text: '', clear: true } } }),
            ),
        ).toEqual([]);
    });

    it('stops a text sent without the boxes ticked by the guest', () => {
        const typed = { p2: { text: 'Lactose', clear: false } };

        expect(
            healthProblems(people, health, state({ drafts: typed })),
        ).toEqual({ p2: 'health_consent' });
        expect(
            healthProblems(
                people,
                health,
                state({ drafts: typed, consent: true }),
            ),
        ).toEqual({ p2: 'health_on_behalf' });
        expect(
            healthProblems(
                people,
                health,
                state({ drafts: typed, consent: true, onBehalf: true }),
            ),
        ).toEqual({});
    });

    it('empties the draft of people just saved after a partial refusal (A1)', () => {
        const typed = {
            p1: { text: 'Arachides', clear: false },
            p2: { text: 'Lactose', clear: false },
        };
        const next = withoutSaved(state({ drafts: typed, consent: true }), [
            'p1',
        ]);

        expect(next.drafts).toEqual({ p2: typed.p2 });
        expect(next.consent).toBe(true);
    });

    it('hides the field of a child when nobody can enter for them (A2)', () => {
        const child = { ...people[0], isChild: true };
        const noReferent = { ...health, enteredById: null };

        expect(noReferentForChild(noReferent, child)).toBe(true);
        expect(noReferentForChild(noReferent, people[0])).toBe(false);
        expect(noReferentForChild(health, child)).toBe(false);
    });
});
