import { generateSiteDocumentJsonSchema } from './site-document.ts';

/** Contenu exact du fichier versionné (indentation à 4, saut de ligne final) : une seule fonction pour le script et les tests. */
export function renderSiteDocumentSchema(): string {
    return `${JSON.stringify(generateSiteDocumentJsonSchema(), null, 4)}\n`;
}
