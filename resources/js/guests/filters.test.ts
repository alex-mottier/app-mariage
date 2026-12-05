import { describe, expect, it } from 'vite-plus/test';
import {
    ALL,
    fromSelectValue,
    hasFilter,
    queryParams,
    toSelectValue,
    withView,
    type GuestQuery,
} from './filters';

const base: GuestQuery = { view: 'people', household: null, group: null };

describe('queryParams', () => {
    it('keeps the address clean for the default list', () => {
        expect(queryParams(base)).toEqual({});
    });

    it('keeps only what departs from the default', () => {
        expect(
            queryParams({ view: 'households', household: null, group: 'g1' }),
        ).toEqual({ view: 'households', group: 'g1' });
        expect(queryParams({ ...base, household: 'h1', group: 'g1' })).toEqual({
            household: 'h1',
            group: 'g1',
        });
    });
});

describe('select values', () => {
    it('maps "all" to null and back', () => {
        expect(fromSelectValue(ALL)).toBeNull();
        expect(fromSelectValue('h1')).toBe('h1');
        expect(toSelectValue(null)).toBe(ALL);
        expect(toSelectValue('h1')).toBe('h1');
    });
});

describe('withView', () => {
    it('drops the household filter when leaving the people view, keeps the group', () => {
        const query: GuestQuery = { ...base, household: 'h1', group: 'g1' };

        expect(withView(query, 'households')).toEqual({
            view: 'households',
            household: null,
            group: 'g1',
        });
        expect(withView(query, 'people').household).toBe('h1');
    });
});

describe('hasFilter', () => {
    it('is true once a household or a group is chosen', () => {
        expect(hasFilter(base)).toBe(false);
        expect(hasFilter({ ...base, group: 'g1' })).toBe(true);
        expect(hasFilter({ ...base, household: 'h1' })).toBe(true);
    });
});
