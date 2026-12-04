/**
 * Seules URL admises dans un bloc (S4) : `https:` ou `mailto:`, ou vide. Module sans dépendance : partagé par la
 * définition Zod (validation, JSON Schema) et par les composants invité (défense en profondeur au rendu).
 */
export const SAFE_URL_PATTERN = /^(https:\/\/\S+|mailto:\S+)?$/;

export function isSafeUrl(value: string): boolean {
    return SAFE_URL_PATTERN.test(value);
}
