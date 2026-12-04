/**
 * « Prochaine action » de l'Accueil (tâche 18f) : le serveur donne les actions dans l'ordre (`GetWeddingHome`) ; ici on
 * choisit celle à montrer et on retient « Plus tard » jusqu'à demain, dans le navigateur (rien de sensible : des clés
 * d'action et un jour). Logique pure ; le stockage est passé en paramètre et peut manquer (mode privé).
 */
type ActionKey = App.Domains.Home.Public.Data.NextActionKey;

const ACTION_KEYS: readonly ActionKey[] = [
    'partnerNames',
    'weddingDate',
    'inviteCoOrganizer',
];

export type NextActionChoice =
    | { kind: 'action'; key: ActionKey; rank: number; total: number }
    | { kind: 'deferred'; total: number }
    | { kind: 'calm' };

/** La première action non reportée, avec son rang parmi toutes (« 2 sur 3 ») ; sinon « tout reporté » ou « calme ». */
export function pickNextAction(
    actions: readonly ActionKey[],
    deferred: readonly ActionKey[],
): NextActionChoice {
    if (actions.length === 0) {
        return { kind: 'calm' };
    }

    const key = actions.find((action) => !deferred.includes(action));

    return key === undefined
        ? { kind: 'deferred', total: actions.length }
        : {
              kind: 'action',
              key,
              rank: actions.indexOf(key) + 1,
              total: actions.length,
          };
}

const storageKey = (slug: string) => `home.deferred.${slug}`;

function dayStamp(today: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
}

/** Les actions reportées aujourd'hui pour ce mariage ; vide si un autre jour, si les données sont illisibles ou sans stockage. */
export function readDeferred(
    storage: Storage | null,
    slug: string,
    today: Date,
): ActionKey[] {
    try {
        const raw = storage?.getItem(storageKey(slug)) ?? null;
        const stored: unknown = raw === null ? null : JSON.parse(raw);

        if (
            typeof stored !== 'object' ||
            stored === null ||
            !('day' in stored) ||
            !('keys' in stored) ||
            stored.day !== dayStamp(today) ||
            !Array.isArray(stored.keys)
        ) {
            return [];
        }

        const keys: unknown[] = stored.keys;

        return ACTION_KEYS.filter((key) => keys.includes(key));
    } catch {
        return [];
    }
}

export function deferAction(
    storage: Storage | null,
    slug: string,
    key: ActionKey,
    today: Date,
): void {
    try {
        const keys = new Set([...readDeferred(storage, slug, today), key]);

        storage?.setItem(
            storageKey(slug),
            JSON.stringify({ day: dayStamp(today), keys: [...keys] }),
        );
    } catch {
        // Stockage refusé : « Plus tard » ne vaut alors que pour la page ouverte.
    }
}

export function resetDeferred(storage: Storage | null, slug: string): void {
    try {
        storage?.removeItem(storageKey(slug));
    } catch {
        // Rien à retenir.
    }
}
