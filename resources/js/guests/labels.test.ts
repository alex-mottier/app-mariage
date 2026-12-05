import { describe, expect, it } from 'vite-plus/test';
import { joinNames, summaryText, withoutHouseholdText } from './labels';

describe('summaryText', () => {
    it('says people then households, in the singular when there is one', () => {
        expect(summaryText(142, 61)).toBe('142 invités dans 61 foyers.');
        expect(summaryText(1, 1)).toBe('Un invité dans un foyer.');
        expect(summaryText(3, 0)).toBe('3 invités dans aucun foyer.');
    });
});

describe('withoutHouseholdText', () => {
    it('is silent without people outside a household', () => {
        expect(withoutHouseholdText(0)).toBeNull();
        expect(withoutHouseholdText(1)).toBe('Un sans foyer.');
        expect(withoutHouseholdText(4)).toBe('4 sans foyer.');
    });
});

describe('joinNames', () => {
    it('joins names, or shows a dash when there are none', () => {
        expect(joinNames(['Amis Tom', 'Famille Léa'])).toBe(
            'Amis Tom, Famille Léa',
        );
        expect(joinNames([])).toBe('—');
    });
});
