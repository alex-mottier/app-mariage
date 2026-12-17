import { t } from '@/guests/t';

type Errors = Record<string, string>;

/**
 * Le refus à montrer pour une action sur des groupes (m125) : le groupe ou les personnes (le nom a son propre champ). Une personne supprimée entre-temps
 * (dans un autre onglet) revient en `person_ids.0` : on prend la première clé `person_ids.*`, sinon rien ne s'affichait.
 */
export function groupRefusal(errors: Errors): string | undefined {
    const personKey = Object.keys(errors).find((key) =>
        key.startsWith('person_ids.'),
    );

    return (
        errors.group ??
        errors.person_ids ??
        (personKey === undefined ? undefined : errors[personKey])
    );
}

/**
 * Un groupe ou une personne disparus répondent 404 (sans fuite) : on le dit plutôt que d'ouvrir la page d'erreur de l'application.
 * À passer en `onHttpException` ; rend `false` pour un 404 (traité), `undefined` sinon (le comportement par défaut).
 */
export function onGone(show: (errors: Errors) => void) {
    return (response: { status: number }): false | undefined => {
        if (response.status !== 404) {
            return undefined;
        }

        show({ person_ids: t('guests.groups.gone') });

        return false;
    };
}
