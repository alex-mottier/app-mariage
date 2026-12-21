import { t } from '@/guests/import-t';

export type ColumnMapping = App.Domains.Guests.Public.Data.ColumnMapping;
export type MappingField = keyof ColumnMapping;

/** Valeur du sélecteur pour « aucune colonne » (un sélecteur n'accepte pas de valeur vide). */
export const NONE = 'none';

/** Les champs d'un invité, dans l'ordre de l'écran ; le prénom est le seul obligatoire. */
export const FIELDS: ReadonlyArray<{
    key: MappingField;
    label:
        | 'guests.field.firstName'
        | 'guests.field.lastName'
        | 'guests.import.map.household'
        | 'guests.field.kind'
        | 'guests.field.email'
        | 'guests.field.phone'
        | 'guests.field.address';
    required: boolean;
}> = [
    { key: 'firstName', label: 'guests.field.firstName', required: true },
    { key: 'lastName', label: 'guests.field.lastName', required: false },
    { key: 'household', label: 'guests.import.map.household', required: false },
    { key: 'kind', label: 'guests.field.kind', required: false },
    { key: 'email', label: 'guests.field.email', required: false },
    { key: 'phone', label: 'guests.field.phone', required: false },
    { key: 'address', label: 'guests.field.address', required: false },
];

/** Lettre de colonne d'un tableur : 0 → A, 25 → Z, 26 → AA. */
export function columnLetter(index: number): string {
    let letter = '';
    let rest = index;

    do {
        letter = String.fromCharCode(65 + (rest % 26)) + letter;
        rest = Math.floor(rest / 26) - 1;
    } while (rest >= 0);

    return letter;
}

/** « Colonne B · Nom » ou, sans titre, « Colonne B ». */
export function columnLabel(index: number, header: string | undefined): string {
    const letter = columnLetter(index);
    const name = header?.trim() ?? '';

    return name === ''
        ? t('guests.import.map.column', { letter })
        : t('guests.import.map.columnNamed', { letter, name });
}

export const toSelectValue = (column: number | null): string =>
    column === null ? NONE : String(column);

export const fromSelectValue = (value: string): number | null =>
    value === NONE ? null : Number(value);

/** Le prénom est choisi et aucune colonne ne sert à deux champs (le serveur revérifie). */
export function isMappingComplete(mapping: ColumnMapping): boolean {
    const used = Object.values(mapping).filter(
        (column): column is number => column !== null,
    );

    return mapping.firstName !== null && new Set(used).size === used.length;
}

/** Corps de la demande : les noms de champs du serveur. */
export function mappingPayload(mapping: ColumnMapping) {
    return {
        first_name: mapping.firstName,
        last_name: mapping.lastName,
        household: mapping.household,
        kind: mapping.kind,
        email: mapping.email,
        phone: mapping.phone,
        address: mapping.address,
    };
}

/** Lignes de données à importer : toutes les lignes du tableur, moins la ligne de titres. */
export const dataRowCount = (rowCount: number, hasHeader: boolean): number =>
    Math.max(0, rowCount - (hasHeader ? 1 : 0));

const PROBLEMS = {
    first_name_missing: 'guests.import.problem.first_name_missing',
    too_long: 'guests.import.problem.too_long',
    unsafe_cell: 'guests.import.problem.unsafe_cell',
    email_invalid: 'guests.import.problem.email_invalid',
    phone_invalid: 'guests.import.problem.phone_invalid',
    kind_invalid: 'guests.import.problem.kind_invalid',
    household_full: 'guests.import.problem.household_full',
} as const;

/** Raison d'une ligne refusée ; un code inconnu du client retombe sur une phrase neutre. */
export function problemText(reason: string): string {
    return reason in PROBLEMS
        ? t(PROBLEMS[reason as keyof typeof PROBLEMS])
        : t('guests.import.failed.unexpected');
}

/** Raison de l'échec d'un import (le serveur ne dit jamais plus qu'un code). */
export function failureText(reason: string | null): string {
    switch (reason) {
        case 'limit_reached':
            return t('guests.import.failed.limit_reached');
        case 'unexpected':
        case null:
            return t('guests.import.failed.unexpected');
        default:
            return t('guests.import.failed.file');
    }
}

/** Taille lisible en Mo (les limites sont des Mo entiers ou presque). */
export const megabytes = (bytes: number): string =>
    `${Math.round((bytes / 1_048_576) * 10) / 10} Mo`.replace('.', ',');
