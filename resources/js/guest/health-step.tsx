import { PRIVACY_PATH } from '@/guest/layouts/guest-layout';
import { th } from '@/guest/health-i18n';
import {
    draftOf,
    MAX_HEALTH_LENGTH,
    needsOnBehalf,
    type HealthErrorCode,
    type HealthState,
} from '@/guest/health-draft';

type Form = App.Domains.Guests.Public.Data.HouseholdRsvpData;
type HealthForm = App.Domains.Guests.Public.Data.HouseholdHealthFormData;

const boxClass =
    'mt-1 size-7 shrink-0 rounded-md border border-input accent-primary';

/**
 * Étape facultative « Allergies et régime » en fin de réponse (34c, S12). Chargée à la demande (import dynamique) : l’entrée invité
 * reste légère pour qui n’a rien à dire. Elle n’envoie rien : l’écran « Répondre » envoie la saisie avec les réponses, en une
 * seule requête par foyer (limite par foyer, m378). Le champ reste vide même quand une valeur existe (m88) : seule la mention
 * « déjà renseigné » le dit. Les deux cases sont décochées au départ ; leur texte est celui de la version publiée.
 */
export default function HealthStep({
    people,
    health,
    state,
    errors,
    onChange,
}: {
    people: Form['people'];
    health: HealthForm;
    state: HealthState;
    errors: Record<string, HealthErrorCode>;
    onChange: (state: HealthState) => void;
}) {
    const setDraft = (personId: string, text: string, clear: boolean) =>
        onChange({
            ...state,
            drafts: { ...state.drafts, [personId]: { text, clear } },
        });
    const another = needsOnBehalf(people, health, state);
    const codes = Object.values(errors);

    return (
        <section
            className="mt-10 border-t border-border pt-6"
            aria-labelledby="health-title"
            data-test="health-step"
        >
            <h2
                id="health-title"
                className="font-display text-xl font-semibold"
            >
                {th('guest.health.title')}{' '}
                <span className="text-base font-normal text-muted-foreground">
                    {th('guest.health.optional')}
                </span>
            </h2>
            <p className="mt-2 text-lg text-muted-foreground">
                {th('guest.health.intro')}
            </p>

            <ul className="mt-4 space-y-5">
                {people.map((person) => {
                    const draft = draftOf(state, person.id);
                    const error = errors[person.id];

                    return (
                        <li key={person.id}>
                            <label
                                htmlFor={`health-${person.id}`}
                                className="text-lg font-semibold"
                            >
                                {th('guest.health.field', {
                                    name: person.firstName,
                                })}
                            </label>
                            <textarea
                                id={`health-${person.id}`}
                                rows={2}
                                maxLength={MAX_HEALTH_LENGTH}
                                autoComplete="off"
                                value={draft.text}
                                placeholder={th('guest.health.placeholder')}
                                aria-invalid={error ? true : undefined}
                                aria-describedby={
                                    error
                                        ? `health-error-${person.id}`
                                        : undefined
                                }
                                data-test="health-field"
                                onChange={(event) =>
                                    setDraft(
                                        person.id,
                                        event.target.value,
                                        false,
                                    )
                                }
                                className="mt-1 min-h-20 w-full rounded-md border border-input bg-background px-4 py-3 text-lg text-foreground"
                            />
                            {person.hasAllergies && (
                                <div className="mt-1 text-lg">
                                    <p
                                        className="text-muted-foreground"
                                        data-test="health-saved"
                                    >
                                        {th('guest.health.saved')}
                                    </p>
                                    {draft.clear ? (
                                        <p
                                            role="status"
                                            className="mt-1 flex flex-wrap items-center gap-x-4"
                                        >
                                            <span>
                                                {th('guest.health.clearing')}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setDraft(
                                                        person.id,
                                                        '',
                                                        false,
                                                    )
                                                }
                                                className="min-h-12 underline underline-offset-4"
                                            >
                                                {th('guest.health.keep')}
                                            </button>
                                        </p>
                                    ) : (
                                        <button
                                            type="button"
                                            data-test="health-clear"
                                            onClick={() =>
                                                setDraft(person.id, '', true)
                                            }
                                            className="min-h-12 underline underline-offset-4"
                                        >
                                            {th('guest.health.clear', {
                                                name: person.firstName,
                                            })}
                                        </button>
                                    )}
                                </div>
                            )}
                            {error && (
                                <p
                                    id={`health-error-${person.id}`}
                                    role="alert"
                                    className="mt-1 text-lg text-destructive-foreground"
                                >
                                    {th(`guest.health.error.${error}`)}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>

            <fieldset className="mt-6 space-y-4">
                <legend className="text-lg font-semibold">
                    {th('guest.health.consent.legend')}
                </legend>
                <label className="flex min-h-12 items-start gap-3 text-lg">
                    <input
                        type="checkbox"
                        checked={state.consent}
                        data-test="health-consent"
                        aria-invalid={
                            codes.includes('health_consent') ? true : undefined
                        }
                        onChange={(event) =>
                            onChange({
                                ...state,
                                consent: event.target.checked,
                            })
                        }
                        className={boxClass}
                    />
                    <span>{health.allergies.body}</span>
                </label>
                {another && (
                    <label className="flex min-h-12 items-start gap-3 text-lg">
                        <input
                            type="checkbox"
                            checked={state.onBehalf}
                            data-test="health-on-behalf"
                            aria-invalid={
                                codes.includes('health_on_behalf')
                                    ? true
                                    : undefined
                            }
                            onChange={(event) =>
                                onChange({
                                    ...state,
                                    onBehalf: event.target.checked,
                                })
                            }
                            className={boxClass}
                        />
                        <span>{health.onBehalf.body}</span>
                    </label>
                )}
                <a
                    href={PRIVACY_PATH}
                    target="_blank"
                    rel="noopener"
                    className="inline-flex min-h-12 items-center text-lg underline underline-offset-4"
                >
                    {th('guest.health.privacy')}
                </a>
            </fieldset>
        </section>
    );
}
