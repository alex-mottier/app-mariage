import { describe, expect, it } from 'vite-plus/test';
import { blankPerson, personFieldsOf, personPayloadOf } from './person-form';

const marie: App.Domains.Guests.Public.Data.PersonData = {
    plusOneAllowed: false,
    plusOneName: null,
    plusOneOfName: null,
    id: '0190aaaa-0000-7000-8000-000000000002',
    firstName: 'Marie',
    lastName: null,
    kind: 'child',
    email: 'marie@example.test',
    phone: null,
    householdId: '0190aaaa-0000-7000-8000-000000000001',
    householdName: 'Famille Martin',
    groups: [],
};

describe('person form', () => {
    it('starts empty, as an adult', () => {
        expect(blankPerson()).toEqual({
            id: null,
            first_name: '',
            last_name: '',
            kind: 'adult',
            email: '',
            phone: '',
            group_ids: [],
            new_groups: [],
            plus_one_allowed: false,
            initial_plus_one_allowed: false,
            is_plus_one: false,
        });
    });

    it('turns a saved person into text fields, never null', () => {
        expect(personFieldsOf(marie)).toEqual({
            id: marie.id,
            first_name: 'Marie',
            last_name: '',
            kind: 'child',
            email: 'marie@example.test',
            phone: '',
            group_ids: [],
            new_groups: [],
            plus_one_allowed: false,
            initial_plus_one_allowed: false,
            is_plus_one: false,
        });
    });

    it('trims, turns empty fields into null and leaves the household out unless asked', () => {
        const fields = {
            ...blankPerson(),
            first_name: '  Léa ',
            email: ' ',
        };

        expect(personPayloadOf(fields, null)).toEqual({
            first_name: 'Léa',
            last_name: null,
            kind: 'adult',
            email: null,
            phone: null,
            group_ids: [],
            new_groups: [],
            plus_one_allowed: false,
        });
        expect(personPayloadOf(fields, 'h1')).toMatchObject({
            household_id: 'h1',
        });
    });

    it('sends the chosen groups for a new person only', () => {
        expect(
            personPayloadOf(
                { ...blankPerson(), group_ids: ['g1', 'g2'] },
                null,
            ),
        ).toMatchObject({ group_ids: ['g1', 'g2'], new_groups: [] });
        expect(
            personPayloadOf(
                { ...blankPerson(), new_groups: ['Cousins'] },
                null,
            ),
        ).toMatchObject({ new_groups: ['Cousins'] });
        expect(
            personPayloadOf(
                { ...personFieldsOf(marie), group_ids: ['g1'] },
                null,
            ),
        ).not.toHaveProperty('group_ids');
        expect(
            personPayloadOf(
                { ...personFieldsOf(marie), new_groups: ['Cousins'] },
                null,
            ),
        ).not.toHaveProperty('new_groups');
    });

    it('never sends the person identifier, the wedding or health data', () => {
        const keys = Object.keys(personPayloadOf(personFieldsOf(marie), null));

        expect(keys).toEqual([
            'first_name',
            'last_name',
            'kind',
            'email',
            'phone',
        ]);
    });

    it('sends the allowance, and nothing for a plus-one who cannot bring one', () => {
        expect(
            personPayloadOf({ ...blankPerson(), plus_one_allowed: true }, null),
        ).toMatchObject({ plus_one_allowed: true });
        expect(
            personFieldsOf({ ...marie, plusOneAllowed: true }),
        ).toMatchObject({ plus_one_allowed: true, is_plus_one: false });

        const plusOne = personFieldsOf({ ...marie, plusOneOfName: 'Léo' });

        const saved = personFieldsOf({ ...marie, plusOneAllowed: true });

        expect(personPayloadOf(saved, null)).not.toHaveProperty(
            'plus_one_allowed',
        );
        expect(
            personPayloadOf({ ...saved, plus_one_allowed: false }, null),
        ).toMatchObject({ plus_one_allowed: false });
        expect(plusOne.is_plus_one).toBe(true);
        expect(personPayloadOf(plusOne, null)).not.toHaveProperty(
            'plus_one_allowed',
        );
    });
});
