import { describe, expect, it } from 'vite-plus/test';
import cases from '../../../tests/Fixtures/blocks/rich-text-length.json';
import { decodeEntities, visibleLength } from './decode-entities.ts';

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

describe('visibleLength (m398)', () => {
    it('counts what the couple sees: entities as one character, tags not at all', () => {
        expect(visibleLength('Pierre &amp; Marie')).toBe(14);
        expect(visibleLength('&lt;3')).toBe(2);
        expect(visibleLength('<p>Salut <a>toi</a></p>')).toBe(9);
        expect(visibleLength('&amp;'.repeat(4500))).toBe(4500);
    });

    it.each(cases)(
        'follows the shared server cases: $name',
        ({ text, length }) => {
            expect(visibleLength(text)).toBe(length);
        },
    );
});
