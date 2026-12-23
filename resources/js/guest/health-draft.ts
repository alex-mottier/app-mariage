type Form = App.Domains.Guests.Public.Data.HouseholdRsvpData;
type HealthForm = App.Domains.Guests.Public.Data.HouseholdHealthFormData;

/** Ce que l’invité a saisi pour une personne : le texte, ou la demande d’effacement (jamais les deux). */
export type HealthDraft = { text: string; clear: boolean };

/** Tout ce que l’étape des allergies garde avant l’envoi : une saisie par personne et les deux cases, décochées au départ. */
export type HealthState = {
    drafts: Record<string, HealthDraft>;
    consent: boolean;
    onBehalf: boolean;
};

/** Les motifs de refus du serveur (`RsvpRefusal`), plus ceux que l’écran détecte avant d’envoyer. */
export type HealthErrorCode =
    | 'health_consent'
    | 'health_on_behalf'
    | 'health_too_long'
    | 'health_stale'
    | 'health_unavailable'
    | 'health_refused';

export type HealthEntry = {
    personId: string;
    allergies: string | null;
    consent?: boolean;
    consentTextId?: string;
    onBehalfConsent?: boolean;
    onBehalfTextId?: string;
};

export const MAX_HEALTH_LENGTH = 2000;

export const emptyHealth: HealthState = {
    drafts: {},
    consent: false,
    onBehalf: false,
};

const codes: readonly string[] = [
    'health_consent',
    'health_on_behalf',
    'health_too_long',
    'health_stale',
    'health_unavailable',
    'health_refused',
];

export const asHealthCode = (reason: unknown): HealthErrorCode | null =>
    typeof reason === 'string' && codes.includes(reason)
        ? (reason as HealthErrorCode)
        : null;

export const draftOf = (state: HealthState, personId: string): HealthDraft =>
    state.drafts[personId] ?? { text: '', clear: false };

const filled = (draft: HealthDraft) => draft.text.trim() !== '';

const forAnother = (health: HealthForm, personId: string) =>
    health.enteredById !== null && health.enteredById !== personId;

/** Sans adulte pour saisir (`enteredById` nul), le serveur refuse toute allergie d'enfant : l'écran ne propose pas le champ (A2). */
export const noReferentForChild = (
    health: HealthForm,
    person: Form['people'][number],
): boolean => health.enteredById === null && person.isChild;

/** Les personnes dont on envoie quelque chose : un texte, ou un effacement. Une case vide laisse l’existant intact (m88). */
export function touchedPeople(
    people: Form['people'],
    state: HealthState,
): Form['people'] {
    return people.filter((person) => {
        const draft = draftOf(state, person.id);

        return filled(draft) || (draft.clear && person.hasAllergies);
    });
}

/** La case « pour les autres personnes du foyer » n’a de sens que si une saisie concerne quelqu’un d’autre que la personne qui saisit. */
export const needsOnBehalf = (
    people: Form['people'],
    health: HealthForm,
    state: HealthState,
): boolean =>
    people.some(
        (person) =>
            filled(draftOf(state, person.id)) && forAnother(health, person.id),
    );

/** Les saisies prêtes à partir : le texte avec les cases et les versions de texte affichées, ou `null` pour effacer. */
export function healthEntries(
    people: Form['people'],
    health: HealthForm,
    state: HealthState,
): HealthEntry[] {
    return touchedPeople(people, state).map((person) => {
        const draft = draftOf(state, person.id);

        if (!filled(draft)) {
            return { personId: person.id, allergies: null };
        }

        const another = forAnother(health, person.id);

        return {
            personId: person.id,
            allergies: draft.text.trim(),
            consent: state.consent,
            consentTextId: health.allergies.id,
            ...(another
                ? {
                      onBehalfConsent: state.onBehalf,
                      onBehalfTextId: health.onBehalf.id,
                  }
                : {}),
        };
    });
}

/** Ce qui manque avant d’envoyer : on n’envoie pas un texte sans la case cochée par l’invité, le serveur le refuserait de toute façon. */
export function healthProblems(
    people: Form['people'],
    health: HealthForm,
    state: HealthState,
): Record<string, HealthErrorCode> {
    const problems: Record<string, HealthErrorCode> = {};

    for (const person of people) {
        const draft = draftOf(state, person.id);

        if (!filled(draft)) {
            continue;
        }

        if (draft.text.trim().length > MAX_HEALTH_LENGTH) {
            problems[person.id] = 'health_too_long';
        } else if (!state.consent) {
            problems[person.id] = 'health_consent';
        } else if (forAnother(health, person.id) && !state.onBehalf) {
            problems[person.id] = 'health_on_behalf';
        }
    }

    return problems;
}

/** Après un refus partiel : vide le brouillon des personnes dont l'allergie vient d'être enregistrée (le champ reste vide, m88). */
export function withoutSaved(
    state: HealthState,
    savedIds: readonly string[],
): HealthState {
    const drafts = { ...state.drafts };

    for (const id of savedIds) {
        delete drafts[id];
    }

    return { ...state, drafts };
}
