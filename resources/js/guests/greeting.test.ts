import { describe, expect, it } from 'vite-plus/test';
import { greetingText, joinFirstNames } from '@/guest/greeting';

describe('guest greeting', () => {
    it('joins one, two and three first names', () => {
        expect(joinFirstNames(['Marie'])).toBe('Marie');
        expect(joinFirstNames(['Marie', 'Paul'])).toBe('Marie et Paul');
        expect(joinFirstNames(['Marie', 'Paul', 'Léo'])).toBe(
            'Marie, Paul et Léo',
        );
    });

    it('greets by first names, or says nothing without names', () => {
        expect(greetingText(['Marie', 'Paul'])).toBe('Bonjour Marie et Paul');
        expect(greetingText([])).toBeNull();
    });
});
