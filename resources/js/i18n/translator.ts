/**
 * Traducteur minimal et typé (ADR 001 : pas de dépendance pour une seule langue). Un dictionnaire est un objet plat
 * `clé -> texte`, la clé est vérifiée à la compilation et `{nom}` est remplacé par un paramètre. La langue du
 * produit est le français ; une seconde langue ajoutera un second dictionnaire du même type, sans changer les
 * composants.
 */
export type Dictionary = Readonly<Record<string, string>>;

export type TranslationParams = Readonly<Record<string, string | number>>;

export type Translator<D extends Dictionary> = (
    key: keyof D & string,
    params?: TranslationParams,
) => string;

export function createTranslator<D extends Dictionary>(
    dictionary: D,
): Translator<D> {
    return (key, params) => {
        const text = dictionary[key];

        if (params === undefined) {
            return text;
        }

        return text.replace(/\{(\w+)\}/g, (placeholder, name: string) =>
            name in params ? String(params[name]) : placeholder,
        );
    };
}
