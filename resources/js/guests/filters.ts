type GuestListView = App.Domains.Guests.Public.Data.GuestListView;

/** Valeur interne de « tous » : un `SelectItem` n'accepte pas de valeur vide. */
export const ALL = '__all__';

/** Les deux statuts qui se filtrent : « sans événement » n'est dans aucun des deux (tâche 35b). */
export type ResponseFilter = 'answered' | 'pending';

export type GuestQuery = {
    view: GuestListView;
    household: string | null;
    group: string | null;
    response: ResponseFilter | null;
};

/**
 * Les paramètres d'adresse d'une liste : seulement ce qui s'écarte de la liste par défaut (vue Personnes, sans filtre),
 * pour garder des adresses courtes et partageables.
 */
export function queryParams(query: GuestQuery): Record<string, string> {
    const params: Record<string, string> = {};

    if (query.view !== 'people') {
        params.view = query.view;
    }

    if (query.household !== null) {
        params.household = query.household;
    }

    if (query.group !== null) {
        params.group = query.group;
    }

    if (query.response !== null) {
        params.response = query.response;
    }

    return params;
}

/** Le filtre de réponse reçu du serveur, qui ne renvoie que `answered`, `pending` ou `null`. */
export const responseFilterOf = (
    response: App.Domains.Guests.Public.Data.GuestResponseStatus | null,
): ResponseFilter | null =>
    response === 'answered' || response === 'pending' ? response : null;

/** Valeur d'un sélecteur de filtre : l'identifiant choisi, ou `ALL` ; et le chemin inverse. */
export const toSelectValue = (id: string | null): string => id ?? ALL;
export const fromSelectValue = (value: string): string | null =>
    value === ALL ? null : value;

/** Le foyer ne se filtre que dans la vue Personnes : un changement de vue l'abandonne. */
export function withView(query: GuestQuery, view: GuestListView): GuestQuery {
    return {
        ...query,
        view,
        household: view === 'people' ? query.household : null,
    };
}

export const hasFilter = (query: GuestQuery): boolean =>
    query.household !== null || query.group !== null || query.response !== null;
