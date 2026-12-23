import { describe, expect, it } from 'vite-plus/test';
import {
    blankHousehold,
    canAddMember,
    fieldsOf,
    MAX_MEMBERS,
    payloadOf,
    withoutMember,
} from './household-form';

const sheet: App.Domains.Guests.Public.Data.HouseholdData = {
    id: 'h1',
    name: 'Famille Martin',
    email: null,
    phone: '+41 79 000 00 00',
    address: null,
    members: [
        {
            plusOneAllowed: false,
            plusOneName: null,
            plusOneOfName: null,
            id: 'p1',
            firstName: 'Marie',
            lastName: null,
            kind: 'adult',
            email: 'marie@example.test',
            phone: null,
            groups: [],
        },
        {
            plusOneAllowed: false,
            plusOneName: null,
            plusOneOfName: null,
            id: 'p2',
            firstName: 'Zoé',
            lastName: 'Martin',
            kind: 'child',
            email: null,
            phone: null,
            groups: [],
        },
    ],
};

describe('household form', () => {
    it('starts a new household with one empty adult', () => {
        const fields = blankHousehold();

        expect(fields.members).toHaveLength(1);
        expect(fields.members[0]).toMatchObject({ id: null, kind: 'adult' });
    });

    it('turns a sheet into text fields, never null', () => {
        const fields = fieldsOf(sheet);

        expect(fields.email).toBe('');
        expect(fields.phone).toBe('+41 79 000 00 00');
        expect(fields.members[0].last_name).toBe('');
        expect(fields.members[1].kind).toBe('child');
    });

    it('sends empty fields as null and trims the rest, keeping the member ids', () => {
        const payload = payloadOf({
            ...fieldsOf(sheet),
            name: '  Famille Martin ',
        });

        expect(payload).toMatchObject({
            name: 'Famille Martin',
            email: null,
            phone: '+41 79 000 00 00',
        });
        expect((payload.members as { id: string | null }[])[0]).toEqual({
            id: 'p1',
            first_name: 'Marie',
            last_name: null,
            kind: 'adult',
            email: 'marie@example.test',
            phone: null,
        });
    });

    it('sends the ids of the people it displayed, even after one is removed from the form', () => {
        const fields = fieldsOf(sheet);
        const payload = payloadOf(withoutMember(fields, 0));

        expect(payload.seen_ids).toEqual(
            fields.members.map((member) => member.id),
        );
        expect((payload.members as object[]).length).toBe(
            fields.members.length - 1,
        );
    });

    it('never sends a field the server does not read (no wedding or household id, no health)', () => {
        const payload = payloadOf(fieldsOf(sheet));

        expect(Object.keys(payload)).toEqual([
            'name',
            'email',
            'phone',
            'address',
            'seen_ids',
            'members',
        ]);
        expect(Object.keys((payload.members as object[])[0])).toEqual([
            'id',
            'first_name',
            'last_name',
            'kind',
            'email',
            'phone',
        ]);
    });

    it('carries the postal address, trimmed, and sends null when empty', () => {
        expect(blankHousehold().address).toBe('');
        expect(fieldsOf({ ...sheet, address: 'Rue du Lac 4' }).address).toBe(
            'Rue du Lac 4',
        );
        expect(fieldsOf(sheet).address).toBe('');
        expect(
            payloadOf({ ...fieldsOf(sheet), address: '  Rue du Lac 4  ' })
                .address,
        ).toBe('Rue du Lac 4');
        expect(payloadOf(fieldsOf(sheet)).address).toBeNull();
    });

    it('sends no allowance for a plus-one, who cannot bring one', () => {
        const fields = fieldsOf(sheet);
        const members = fields.members.map((member, at) =>
            at === 0 ? { ...member, is_plus_one: true } : member,
        );
        const sent = payloadOf({ ...fields, members }).members as object[];

        expect(sent[0]).not.toHaveProperty('plus_one_allowed');
    });

    it('sends the allowance of a saved member only when it changed', () => {
        const fields = fieldsOf(sheet);
        const untouched = payloadOf(fields).members as object[];
        const members = fields.members.map((member, at) =>
            at === 1 ? { ...member, plus_one_allowed: true } : member,
        );
        const sent = payloadOf({ ...fields, members }).members as object[];

        expect(untouched[1]).not.toHaveProperty('plus_one_allowed');
        expect(sent[1]).toMatchObject({ plus_one_allowed: true });
    });

    it('removes a member but never the last one', () => {
        const two = fieldsOf(sheet);
        const one = withoutMember(two, 0);

        expect(one.members.map((member) => member.id)).toEqual(['p2']);
        expect(withoutMember(one, 0)).toBe(one);
    });

    it('stops adding members at the maximum', () => {
        const full = {
            ...blankHousehold(),
            members: Array.from({ length: MAX_MEMBERS }, () => ({
                ...blankHousehold().members[0],
            })),
        };

        expect(canAddMember(blankHousehold())).toBe(true);
        expect(canAddMember(full)).toBe(false);
    });
});
