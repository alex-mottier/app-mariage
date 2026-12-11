import { plusOneChanged, type MemberFields } from '@/guests/household-form';

type Person = App.Domains.Guests.Public.Data.PersonData;

/** Une personne neuve : tous les champs vides, adulte par défaut (le foyer se choisit à part). */
export const blankPerson = (): MemberFields => ({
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

export const personFieldsOf = (person: Person): MemberFields => ({
    id: person.id,
    first_name: person.firstName,
    last_name: person.lastName ?? '',
    kind: person.kind,
    email: person.email ?? '',
    phone: person.phone ?? '',
    group_ids: [],
    new_groups: [],
    plus_one_allowed: person.plusOneAllowed,
    initial_plus_one_allowed: person.plusOneAllowed,
    is_plus_one: person.plusOneOfName !== null,
});

/**
 * Ce qui part au serveur : un champ vide devient `null`, les espaces autour sont retirés ; `householdId` n'est envoyé qu'à la
 * création (une personne existante ne change pas de foyer) et `null` laisse le serveur créer un foyer d'une personne ;
 * `group_ids` suit la même règle (création seulement, 24f) ; `plus_one_allowed` part à la création, et à la modification seulement si la case a changé, jamais pour un +1 (32c2).
 */
export function personPayloadOf(
    fields: MemberFields,
    householdId: string | null,
): Record<string, unknown> {
    const clean = (value: string): string | null => {
        const trimmed = value.trim();

        return trimmed === '' ? null : trimmed;
    };

    return {
        first_name: fields.first_name.trim(),
        last_name: clean(fields.last_name),
        kind: fields.kind,
        email: clean(fields.email),
        phone: clean(fields.phone),
        ...(householdId === null ? {} : { household_id: householdId }),
        ...(fields.id === null
            ? { group_ids: fields.group_ids, new_groups: fields.new_groups }
            : {}),
        ...(plusOneChanged(fields)
            ? { plus_one_allowed: fields.plus_one_allowed }
            : {}),
    };
}
