import { decodeEntities } from '../decode-entities.ts';

/**
 * Texte à paragraphes (voir `richText`) : un `<p>` par bloc de texte séparé par une ligne vide. Du texte React, jamais du HTML
 * (S4) : un balisage saisi s'affiche tel quel, il ne s'exécute pas.
 */
export function Paragraphs({ text }: { text: string }) {
    const paragraphs = text
        .split(/\n{2,}/)
        .map((paragraph) => paragraph.trim())
        .filter((paragraph) => paragraph !== '');

    return (
        <>
            {paragraphs.map((paragraph, index) => (
                <p key={index} className="mt-2 whitespace-pre-line">
                    {decodeEntities(paragraph)}
                </p>
            ))}
        </>
    );
}
