import { describe, expect, it } from 'vite-plus/test';
import { decodeEntities } from './decode-entities.ts';

describe('decodeEntities', () => {
    it('restores the characters the server escaped', () => {
        expect(
            decodeEntities('Pierre &amp; Marie &lt; 3 a&#64;b.fr &#x41;'),
        ).toBe('Pierre & Marie < 3 a@b.fr A');
    });

    it('decodes once only and leaves invalid references alone', () => {
        expect(decodeEntities('&amp;lt;')).toBe('&lt;');
        expect(decodeEntities('&#0; &#xD800; &#99999999; &unknown;')).toBe(
            '&#0; &#xD800; &#99999999; &unknown;',
        );
    });
});
