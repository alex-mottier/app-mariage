import { describe, expect, it } from 'vite-plus/test';
import {
    allSelected,
    emptySelection,
    keepVisible,
    personIds,
    toggle,
    toggleAll,
} from './selection';

describe('selection', () => {
    it('toggles one id without mutating the original', () => {
        const one = toggle(emptySelection, 'a');

        expect([...one]).toEqual(['a']);
        expect(emptySelection.size).toBe(0);
        expect(toggle(one, 'a').size).toBe(0);
    });

    it('selects every displayed id, then clears them, leaving hidden ones alone', () => {
        const hidden = toggle(emptySelection, 'z');
        const all = toggleAll(hidden, ['a', 'b']);

        expect(allSelected(all, ['a', 'b'])).toBe(true);
        expect([...toggleAll(all, ['a', 'b'])]).toEqual(['z']);
    });

    it('says no for an empty list', () => {
        expect(allSelected(emptySelection, [])).toBe(false);
    });

    it('drops ids that a filter has hidden', () => {
        const selected = toggleAll(emptySelection, ['a', 'b']);

        expect([...keepVisible(selected, ['b', 'c'])]).toEqual(['b']);
    });

    it('lists the ids in display order', () => {
        const selected = toggleAll(emptySelection, ['b', 'a']);

        expect(personIds(selected, ['a', 'b', 'c'])).toEqual(['a', 'b']);
    });
});
