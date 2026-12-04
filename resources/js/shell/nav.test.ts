import { describe, expect, it } from 'vite-plus/test';
import { pagesFor, shellNavFor } from './nav';

describe('shellNavFor', () => {
    it('lists only the entries whose page exists (hidden, not greyed out)', () => {
        const keys = shellNavFor('lea-marc').map((item) => item.key);

        expect(keys).toEqual(['home']);
    });

    it('points home at the wedding when one is open, at the dashboard otherwise', () => {
        expect(
            new URL(shellNavFor('lea-marc')[0].href, 'https://x.invalid')
                .pathname,
        ).toBe('/w/lea-marc');
        expect(
            new URL(shellNavFor(null)[0].href, 'https://x.invalid').pathname,
        ).toBe('/dashboard');
    });

    it('gives each entry its own go-to letter', () => {
        const letters = shellNavFor('x').map((item) => item.shortcut);

        expect(new Set(letters).size).toBe(letters.length);
    });

    it('shows the wedding pages when a wedding is open, the account home for an account without wedding, nothing otherwise', () => {
        expect(pagesFor('lea-marc', 2).map((item) => item.key)).toEqual([
            'home',
        ]);
        expect(pagesFor(null, 0).map((item) => item.key)).toEqual(['home']);
        expect(pagesFor(null, 2)).toEqual([]);
    });
});
