const date = new Intl.DateTimeFormat('fr-CH', {
    dateStyle: 'long',
    timeStyle: 'short',
});

/** Date lisible d'un horodatage ISO (heure du navigateur) ; vide si l'horodatage est illisible. */
export function formatSentAt(iso: string): string {
    const parsed = new Date(iso);

    return Number.isNaN(parsed.getTime()) ? '' : date.format(parsed);
}

type Status = App.Domains.Guests.Public.Data.EventResponseStatus;
type Row = App.Domains.Guests.Public.Data.EventResponseRowData;

export type StatusFilter = Status | 'all';

/** Les lignes d'une catégorie (`all` : toutes), l'ordre du serveur conservé. */
export function rowsFor(rows: Row[], filter: StatusFilter): Row[] {
    return filter === 'all'
        ? rows
        : rows.filter((row) => row.status === filter);
}
