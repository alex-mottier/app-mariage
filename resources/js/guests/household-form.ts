type Household = App.Domains.Guests.Public.Data.HouseholdData;
type PersonKind = App.Domains.Core.Public.PersonKind;

/** Un membre dans le formulaire : champs texte jamais `null` (un champ vide est `''`), `id` null pour une personne à créer. */
export type MemberFields = {
    id: string | null;
    first_name: string;
    last_name: string;
    kind: PersonKind;
    email: string;
    phone: string;
    /** Groupes choisis pour une personne à créer (24f) ; une personne enregistrée gère ses groupes à part. */
    group_ids: string[];
    /** Noms de groupes à créer avec la personne (24f), sans événement ni droit. */
    new_groups: string[];
    /** Peut venir accompagné(e) (32c2) : envoyé avec « Enregistrer », sauf pour un +1 (il n'en a pas). */
    plus_one_allowed: boolean;
    /** Valeur de la case à l'ouverture : une personne enregistrée ne l'envoie que si elle a changé, pour ne pas écraser un accord modifié entre-temps. */
    initial_plus_one_allowed: boolean;
    /** Cette personne est le +1 de quelqu'un (32c2) : pas de case, rien n'est envoyé. */
    is_plus_one: boolean;
};

export type HouseholdFields = {
    name: string;
    email: string;
    phone: string;
    /** Adresse postale du foyer (57a), texte libre. */
    address: string;
    members: MemberFields[];
    /** Les personnes que le formulaire a affichées à l'ouverture : seules celles-là peuvent être retirées (m160). */
    seenIds: string[];
};

/** Plafond d'une demande : le même que `config('guests.max_household_members')` (le serveur revérifie). */
export const MAX_MEMBERS = 20;

export const blankMember = (): MemberFields => ({
    id: null,
    first_name: '',
    last_name: '',
    kind: 'adult',
    email: '',
    phone: '',
    group_ids: [],
    new_groups: [],
    plus_one_allowed: false,
    initial_plus_one_allowed: false,
    is_plus_one: false,
});

/** Un foyer neuf : une personne vide, prête à saisir. */
export const blankHousehold = (): HouseholdFields => ({
    name: '',
    email: '',
    phone: '',
    address: '',
    members: [blankMember()],
    seenIds: [],
});

export const fieldsOf = (household: Household): HouseholdFields => ({
    name: household.name,
    email: household.email ?? '',
    phone: household.phone ?? '',
    address: household.address ?? '',
    members: household.members.map((member) => ({
        id: member.id,
        first_name: member.firstName,
        last_name: member.lastName ?? '',
        kind: member.kind,
        email: member.email ?? '',
        phone: member.phone ?? '',
        group_ids: [],
        new_groups: [],
        plus_one_allowed: member.plusOneAllowed,
        initial_plus_one_allowed: member.plusOneAllowed,
        is_plus_one: member.plusOneOfName !== null,
    })),
    seenIds: household.members.map((member) => member.id),
});

/** La case part pour une personne à créer, ou si elle a changé ; jamais pour un +1 (il n'en a pas). */
export const plusOneChanged = (member: MemberFields): boolean =>
    !member.is_plus_one &&
    (member.id === null ||
        member.plus_one_allowed !== member.initial_plus_one_allowed);

/**
 * Ce qui part au serveur : un champ vide devient `null` (le serveur le range comme « pas de valeur »), les espaces
 * autour sont retirés. Le serveur reste seul juge du format.
 */
export function payloadOf(fields: HouseholdFields): Record<string, unknown> {
    const clean = (value: string): string | null => {
        const trimmed = value.trim();

        return trimmed === '' ? null : trimmed;
    };

    return {
        name: fields.name.trim(),
        email: clean(fields.email),
        phone: clean(fields.phone),
        address: clean(fields.address),
        seen_ids: fields.seenIds,
        members: fields.members.map((member) => ({
            id: member.id,
            first_name: member.first_name.trim(),
            last_name: clean(member.last_name),
            kind: member.kind,
            email: clean(member.email),
            phone: clean(member.phone),
            ...(member.id === null
                ? { group_ids: member.group_ids, new_groups: member.new_groups }
                : {}),
            ...(plusOneChanged(member)
                ? { plus_one_allowed: member.plus_one_allowed }
                : {}),
        })),
    };
}

export const canAddMember = (fields: HouseholdFields): boolean =>
    fields.members.length < MAX_MEMBERS;

/** Retire la personne à cet index, jamais la dernière : un foyer a toujours une personne. */
export function withoutMember(
    fields: HouseholdFields,
    index: number,
): HouseholdFields {
    return fields.members.length <= 1
        ? fields
        : {
              ...fields,
              members: fields.members.filter((_, at) => at !== index),
          };
}
