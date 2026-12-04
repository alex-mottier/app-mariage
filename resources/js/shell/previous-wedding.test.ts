import { describe, expect, it } from 'vite-plus/test';
import {
    PREVIOUS_WEDDING_KEY,
    readPrevious,
    recordVisit,
} from './previous-wedding';

function memoryStorage(initial: Record<string, string> = {}) {
    const data = new Map(Object.entries(initial));

    return {
        getItem: (key: string) => data.get(key) ?? null,
        setItem: (key: string, value: string) => void data.set(key, value),
    };
}

describe('recordVisit', () => {
    it('keeps the wedding opened before as the previous one', () => {
        const storage = memoryStorage();

        expect(recordVisit(storage, 'alpha')).toEqual({
            current: 'alpha',
            previous: null,
        });
        expect(recordVisit(storage, 'bravo')).toEqual({
            current: 'bravo',
            previous: 'alpha',
        });
        expect(recordVisit(storage, 'bravo')).toEqual({
            current: 'bravo',
            previous: 'alpha',
        });
        expect(recordVisit(storage, 'alpha')).toEqual({
            current: 'alpha',
            previous: 'bravo',
        });
    });

    it('ignores a refused or full storage', () => {
        const storage = {
            getItem: () => null,
            setItem: () => {
                throw new Error('quota');
            },
        };

        expect(recordVisit(storage, 'alpha').current).toBe('alpha');
    });
});

describe('readPrevious', () => {
    it('returns the previous wedding only if the account still has it and it is not the open one', () => {
        const storage = memoryStorage();
        recordVisit(storage, 'alpha');
        recordVisit(storage, 'bravo');

        expect(readPrevious(storage, ['alpha', 'bravo'], 'bravo')).toBe(
            'alpha',
        );
        expect(readPrevious(storage, ['bravo'], 'bravo')).toBeNull();
    });

    it('gives the last wedding opened when no wedding is open, or before the open one is recorded', () => {
        const storage = memoryStorage();
        recordVisit(storage, 'alpha');
        recordVisit(storage, 'bravo');

        expect(readPrevious(storage, ['alpha', 'bravo'], null)).toBe('bravo');
        expect(
            readPrevious(storage, ['alpha', 'bravo', 'charlie'], 'charlie'),
        ).toBe('bravo');
        expect(readPrevious(storage, ['alpha'], null)).toBeNull();
    });

    it('never trusts what the storage holds: garbage and foreign slugs are ignored', () => {
        for (const raw of [
            'not json',
            '[]',
            '{"previous":42}',
            '{"previous":"../x"}',
            '{"previous":"<b>"}',
        ]) {
            const storage = memoryStorage({ [PREVIOUS_WEDDING_KEY]: raw });

            expect(
                readPrevious(storage, ['alpha', '../x', '<b>'], null),
            ).toBeNull();
        }
    });
});
