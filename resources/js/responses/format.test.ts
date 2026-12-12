import { describe, expect, it } from 'vite-plus/test';
import { formatSentAt, rowsFor } from './format';

const row = (name: string, status: 'yes' | 'no' | 'pending') => ({
    personId: name,
    name,
    householdId: 'h',
    householdName: 'Famille',
    status,
    answeredAt: null,
});

describe('rowsFor', () => {
    const rows = [row('Anna', 'yes'), row('Ben', 'no'), row('Cléo', 'pending')];

    it('keeps everybody for all, in the server order', () => {
        expect(rowsFor(rows, 'all').map((r) => r.name)).toEqual([
            'Anna',
            'Ben',
            'Cléo',
        ]);
    });

    it('keeps one category', () => {
        expect(rowsFor(rows, 'no').map((r) => r.name)).toEqual(['Ben']);
        expect(rowsFor(rows, 'pending').map((r) => r.name)).toEqual(['Cléo']);
    });
});

describe('formatSentAt', () => {
    it('writes a French date', () => {
        expect(formatSentAt('2027-03-04T10:30:00+01:00')).toContain(
            'mars 2027',
        );
    });

    it('is empty for an unreadable date', () => {
        expect(formatSentAt('nope')).toBe('');
    });
});
