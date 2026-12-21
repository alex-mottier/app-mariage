import { describe, expect, it } from 'vite-plus/test';
import {
    columnLabel,
    columnLetter,
    dataRowCount,
    failureText,
    fromSelectValue,
    isMappingComplete,
    mappingPayload,
    megabytes,
    NONE,
    problemText,
    toSelectValue,
    type ColumnMapping,
} from './import-form';

const mapping = (change: Partial<ColumnMapping> = {}): ColumnMapping => ({
    firstName: 0,
    lastName: 1,
    household: null,
    kind: null,
    email: 2,
    phone: null,
    address: null,
    ...change,
});

describe('column names', () => {
    it('letters columns like a spreadsheet', () => {
        expect([0, 1, 25, 26, 27, 51, 52].map(columnLetter)).toEqual([
            'A',
            'B',
            'Z',
            'AA',
            'AB',
            'AZ',
            'BA',
        ]);
    });

    it('names a column with its title, or by its letter when it has none', () => {
        expect(columnLabel(1, 'Nom')).toBe('Colonne B · Nom');
        expect(columnLabel(1, '  ')).toBe('Colonne B');
        expect(columnLabel(1, undefined)).toBe('Colonne B');
    });
});

describe('mapping', () => {
    it('is complete with a first name and one column per field', () => {
        expect(isMappingComplete(mapping())).toBe(true);
    });

    it('is not complete without a first name, nor with a column used twice', () => {
        expect(isMappingComplete(mapping({ firstName: null }))).toBe(false);
        expect(isMappingComplete(mapping({ lastName: 0 }))).toBe(false);
    });

    it('round-trips a column through the select value, "none" standing for no column', () => {
        expect(toSelectValue(null)).toBe(NONE);
        expect(toSelectValue(3)).toBe('3');
        expect(fromSelectValue(NONE)).toBeNull();
        expect(fromSelectValue('3')).toBe(3);
        expect(fromSelectValue('0')).toBe(0);
    });

    it('sends the server field names', () => {
        expect(mappingPayload(mapping())).toEqual({
            first_name: 0,
            last_name: 1,
            household: null,
            kind: null,
            email: 2,
            phone: null,
            address: null,
        });
    });

    it('counts the data rows without the header line, never below zero', () => {
        expect(dataRowCount(151, true)).toBe(150);
        expect(dataRowCount(150, false)).toBe(150);
        expect(dataRowCount(0, true)).toBe(0);
    });
});

describe('messages', () => {
    it('explains every row refusal in French, and falls back on a neutral sentence', () => {
        expect(problemText('unsafe_cell')).toContain('formule');
        expect(problemText('first_name_missing')).toBe('Prénom manquant.');
        expect(problemText('something_new')).toContain('erreur');
    });

    it('says that nothing was added when an import fails', () => {
        expect(failureText('limit_reached')).toContain('rien n’a été ajouté');
        expect(failureText('unsafe_xml')).toContain('rien n’a été ajouté');
        expect(failureText(null)).toContain('rien n’a été ajouté');
    });

    it('writes sizes in megabytes with a decimal comma', () => {
        expect(megabytes(2_097_152)).toBe('2 Mo');
        expect(megabytes(1_572_864)).toBe('1,5 Mo');
    });
});
