import { describe, expect, it } from 'vite-plus/test';
import {
    firstName,
    formatMilestoneDate,
    formatToday,
    titleParts,
} from './labels';

describe('titleParts', () => {
    it('highlights the number of days left', () => {
        expect(titleParts(191)).toEqual({
            before: 'Plus que ',
            highlight: '191',
            after: ' jours.',
        });
    });

    it('has plain sentences for tomorrow, today, a missing date and the past', () => {
        expect(titleParts(1).highlight).toBeNull();
        expect(titleParts(1).before).toBe('Plus qu’un jour.');
        expect(titleParts(0).before).toBe('C’est aujourd’hui.');
        expect(titleParts(null).before).toBe('La date reste à définir.');
        expect(titleParts(-1).before).toBe('Mariage célébré hier.');
        expect(titleParts(-12)).toEqual({
            before: 'Mariage célébré il y a ',
            highlight: '12',
            after: ' jours.',
        });
    });
});

describe('firstName', () => {
    it('takes the first word of the account name', () => {
        expect(firstName('Léa Morel')).toBe('Léa');
        expect(firstName('  Marc ')).toBe('Marc');
        expect(firstName('')).toBeNull();
        expect(firstName(undefined)).toBeNull();
    });
});

describe('dates', () => {
    it('writes today with its weekday', () => {
        expect(formatToday(new Date(2026, 11, 4))).toBe('vendredi 4 décembre');
    });

    it('writes a milestone date, with the year when asked', () => {
        expect(formatMilestoneDate('2027-06-13', true)).toBe('13 juin 2027');
        expect(formatMilestoneDate('2027-05-14', false)).toBe('14 mai');
    });
});
