import { t } from '@/i18n';

type TextKey = Parameters<typeof t>[0];

/**
 * Titre d'un panneau de fiche, commun à tous : le nom de la fiche chargée par la page (prop `prop`) quand elle correspond à
 * l'identifiant du panneau, `fallback` tant qu'elle charge, `fresh` pour un panneau sans identifiant (fiche à créer). Un module
 * à part des panneaux : le registre est chargé avec le back-office entier, les panneaux à la demande (budget de poids).
 */
export function panelTitleOf<Item extends { id: string }>(
    prop: string,
    fresh: TextKey,
    fallback: TextKey,
    name: (item: Item) => string,
) {
    return (
        id: string | null,
        props: Readonly<Record<string, unknown>> | undefined,
    ): string => {
        if (id === null) {
            return t(fresh);
        }

        const item = props?.[prop] as Item | null | undefined;

        return item?.id === id ? name(item) : t(fallback);
    };
}
