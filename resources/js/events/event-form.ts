type EventData = App.Domains.Core.Public.Data.EventData;

/** Un événement dans le formulaire : champs texte jamais `null` (un champ vide est `''`). Heures au format `datetime-local`. */
export type EventFields = {
    name: string;
    venue: string;
    address: string;
    starts_at: string;
    ends_at: string;
    rsvp_enabled: boolean;
};

/** Un événement neuf : réponses ouvertes, le reste à préciser. */
export const blankEvent = (): EventFields => ({
    name: '',
    venue: '',
    address: '',
    starts_at: '',
    ends_at: '',
    rsvp_enabled: true,
});

export const fieldsOf = (event: EventData): EventFields => ({
    name: event.name,
    venue: event.venue ?? '',
    address: event.address ?? '',
    starts_at: event.startsAt ?? '',
    ends_at: event.endsAt ?? '',
    rsvp_enabled: event.rsvpEnabled,
});

/** Le corps envoyé au serveur : un champ vide devient `null` ; jamais d'identifiant de mariage (le serveur le décide). */
export const payloadOf = (fields: EventFields) => ({
    name: fields.name.trim(),
    venue: fields.venue.trim() || null,
    address: fields.address.trim() || null,
    starts_at: fields.starts_at || null,
    ends_at: fields.ends_at || null,
    rsvp_enabled: fields.rsvp_enabled,
});

/** Les moments proposés à l'état vide (maquette) : clé du texte, nom créé tel qu'affiché. */
export const SUGGESTIONS = [
    'events.empty.civil',
    'events.empty.ceremony',
    'events.empty.cocktail',
    'events.empty.meal',
    'events.empty.brunch',
] as const;

/** Ajoute ou retire un moment de la sélection, sans toucher à l'ordre des autres. */
export function toggleName(
    selected: readonly string[],
    name: string,
): string[] {
    return selected.includes(name)
        ? selected.filter((current) => current !== name)
        : [...selected, name];
}

const FORMAT = new Intl.DateTimeFormat('fr-CH', {
    weekday: 'short',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'UTC',
});

/**
 * « sam. 12 juin 2027 à 15:00 » pour une heure du lieu `Y-m-dTH:i`. L'heure est « murale » : on la lit en UTC pour qu'aucun
 * fuseau du navigateur ne la décale.
 */
export function formatWallTime(value: string): string {
    return FORMAT.format(new Date(`${value}:00Z`));
}
