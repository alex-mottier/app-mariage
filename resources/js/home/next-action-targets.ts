type ActionKey = App.Domains.Home.Public.Data.NextActionKey;

/**
 * Où mène le bouton principal d'une prochaine action. Vide tant que la page n'existe pas : la carte montre alors
 * une note, jamais un bouton qui ne mène nulle part. La tâche qui livre la page donne ici son adresse :
 * `partnerNames` et `weddingDate` (tâche 22 : la console, puis Réglages du mariage, tâche 56), `inviteCoOrganizer`
 * (tâche 55 : équipe).
 */
const targets: Partial<Record<ActionKey, (slug: string) => string>> = {};

export function actionHref(key: ActionKey, slug: string): string | null {
    return targets[key]?.(slug) ?? null;
}
