/**
 * Le document de site stocke une langue par clé : `{ "fr": DonnéesPuck }`. Puck n'édite qu'UNE langue à la fois, sans champ
 * multilingue : on lui donne `document[locale]` et on remet son résultat à cette même clé, les autres langues intactes.
 */
import type { Data } from '@puckeditor/core';
import {
    DEFAULT_LOCALE,
    isLocale,
    siteDocumentSchema,
    type PuckData,
    type SiteDocument,
} from '../site-document.ts';

export class LocaleMissing extends Error {}

/** Parse et valide le document reçu du serveur (même Zod que la génération du JSON Schema). */
export function parseDocument(json: string): SiteDocument {
    return siteDocumentSchema().parse(JSON.parse(json));
}

/** Les données Puck d'une langue ; la langue par défaut doit exister, une autre est créée vide à la demande. */
export function loadLocale(
    document: SiteDocument,
    locale: string = DEFAULT_LOCALE,
): PuckData {
    if (!isLocale(locale)) {
        throw new LocaleMissing(`Unknown locale "${locale}".`);
    }

    const data = document[locale];

    if (data === undefined) {
        if (locale === DEFAULT_LOCALE) {
            throw new LocaleMissing(`Document has no "${locale}" locale.`);
        }

        return { root: { props: {} }, content: [], zones: {} };
    }

    return data;
}

/** Remet les données Puck d'une langue dans le document, après les avoir validées ; les autres langues sont conservées. */
export function saveLocale(
    document: SiteDocument,
    locale: string,
    data: Data,
): SiteDocument {
    if (!isLocale(locale)) {
        throw new LocaleMissing(`Unknown locale "${locale}".`);
    }

    const schema = siteDocumentSchema();
    const next = { ...document, [locale]: data };

    return schema.parse(next);
}
