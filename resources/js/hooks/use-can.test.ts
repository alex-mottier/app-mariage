import { describe, expect, it } from 'vite-plus/test';
import { canDo } from './use-can';

describe('canDo', () => {
    const can = { permissions: { 'guests.view': true, 'budget.view': false } };

    it('is true only for a permission shared as true', () => {
        expect(canDo(can, 'guests.view')).toBe(true);
        expect(canDo(can, 'budget.view')).toBe(false);
    });

    it('hides what is unknown or when nothing is shared', () => {
        expect(canDo(can, 'team.manage')).toBe(false);
        expect(canDo(undefined, 'guests.view')).toBe(false);
    });
});
