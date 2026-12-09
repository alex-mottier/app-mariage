import { describe, expect, it } from 'vite-plus/test';
import {
    blankEvent,
    fieldsOf,
    formatWallTime,
    payloadOf,
    toggleName,
} from './event-form';

const event: App.Domains.Core.Public.Data.EventData = {
    id: '0190aaaa-0000-7000-8000-000000000001',
    name: 'Cérémonie',
    venue: null,
    address: 'Rue du Lac 4, Vevey',
    startsAt: '2027-06-12T15:00',
    endsAt: null,
    rsvpEnabled: false,
    mapUrl: 'https://www.openstreetmap.org/search?query=x',
};

describe('event form', () => {
    it('starts blank with the replies open', () => {
        expect(blankEvent()).toEqual({
            name: '',
            venue: '',
            address: '',
            starts_at: '',
            ends_at: '',
            rsvp_enabled: true,
        });
    });

    it('fills the fields from the sheet, an empty string for a missing value', () => {
        expect(fieldsOf(event)).toEqual({
            name: 'Cérémonie',
            venue: '',
            address: 'Rue du Lac 4, Vevey',
            starts_at: '2027-06-12T15:00',
            ends_at: '',
            rsvp_enabled: false,
        });
    });

    it('sends null for an empty field and never a wedding id', () => {
        expect(payloadOf({ ...blankEvent(), name: ' Repas ' })).toEqual({
            name: 'Repas',
            venue: null,
            address: null,
            starts_at: null,
            ends_at: null,
            rsvp_enabled: true,
        });
    });

    it('toggles a suggestion without moving the others', () => {
        expect(toggleName(['A', 'B'], 'C')).toEqual(['A', 'B', 'C']);
        expect(toggleName(['A', 'B', 'C'], 'B')).toEqual(['A', 'C']);
    });

    it('reads a wall time as given, whatever the time zone of the browser', () => {
        expect(formatWallTime('2027-06-12T15:00')).toContain('15:00');
        expect(formatWallTime('2027-06-12T15:00')).toContain('12');
    });
});
