import { describe, expect, it } from 'vite-plus/test';
import { parsePanel, withPanel } from './panel';

describe('parsePanel', () => {
    it('reads a type and an optional id from the query string', () => {
        expect(parsePanel('?panel=guest:0190-abc')).toEqual({
            type: 'guest',
            id: '0190-abc',
        });
        expect(parsePanel('?a=1&panel=help')).toEqual({
            type: 'help',
            id: null,
        });
    });

    it('rejects absent, empty or malformed values', () => {
        for (const search of [
            '',
            '?panel=',
            '?panel=Guest',
            '?panel=<script>',
            '?panel=a:b:c',
            '?panel=guest:%3Cb%3E',
            '?panel=../etc',
            `?panel=${'a'.repeat(40)}`,
        ]) {
            expect(parsePanel(search)).toBeNull();
        }
    });
});

describe('withPanel', () => {
    it('opens and closes the panel while keeping the rest of the URL', () => {
        const opened = withPanel('/w/demo/guests?filter=x#top', {
            type: 'guest',
            id: '1',
        });

        expect(opened).toBe('/w/demo/guests?filter=x&panel=guest%3A1#top');
        expect(withPanel(opened, null)).toBe('/w/demo/guests?filter=x#top');
    });

    it('never leaves the current origin', () => {
        expect(withPanel('https://evil.example/x', null)).toBe('/x');
    });

    it('never produces a protocol-relative path (//host)', () => {
        for (const url of [
            '/a/..//evil.com?panel=x',
            '//evil.com/x?panel=x',
            '///evil.com',
            '/\\evil.com',
            '/a/..\\/evil.com',
            '\\\\evil.com',
        ]) {
            for (const panel of [null, { type: 'guest', id: '1' }]) {
                const result = withPanel(url, panel);

                expect(result.startsWith('/')).toBe(true);
                expect(result.startsWith('//')).toBe(false);
                expect(new URL(result, 'https://app.test').origin).toBe(
                    'https://app.test',
                );
            }
        }

        expect(withPanel('/a/..//evil.com?panel=x', null)).toBe('/evil.com');
    });
});
