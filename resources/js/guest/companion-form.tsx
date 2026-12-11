import { t } from '@/guest/i18n';

type Companion = App.Domains.Guests.Public.Data.RsvpCompanionData;

/** Ce que l’invité a choisi pour un accompagnant, avant l’envoi : il vient (prénom, nom) ou non. */
export type CompanionDraft = { coming: boolean; first: string; last: string };

export const squash = (value: string) => value.replace(/\s+/g, ' ').trim();

export const savedDraft = (companion: Companion): CompanionDraft => ({
    coming: companion.firstName !== null,
    first: companion.firstName ?? '',
    last: companion.lastName ?? '',
});

export const isDirty = (
    companion: Companion,
    draft: CompanionDraft,
): boolean => {
    const saved = savedDraft(companion);

    return (
        draft.coming !== saved.coming ||
        (draft.coming &&
            (squash(draft.first) !== saved.first ||
                squash(draft.last) !== saved.last))
    );
};

const fieldClass =
    'mt-1 min-h-14 w-full rounded-md border border-input bg-background px-4 text-lg text-foreground';

const choiceClass = (active: boolean) =>
    `min-h-14 flex-1 rounded-md border px-4 text-lg font-semibold ${
        active
            ? 'border-primary bg-primary text-primary-foreground'
            : 'border-input bg-background text-foreground'
    }`;

/**
 * « Venez-vous accompagné(e) ? » sous une personne qui a droit à un accompagnant (32d) : oui ou non, prénom (obligatoire) et nom
 * (facultatif). Il n’envoie rien : le choix remonte à l’écran, qui l’envoie avec les réponses (« Tout est bon, envoyer »). `error`
 * est le refus du serveur, affiché ici, sur le champ. Texte brut, borné par `maxLength` (le serveur relit tout).
 */
export function CompanionForm({
    companion,
    draft,
    error,
    onChange,
}: {
    companion: Companion;
    draft: CompanionDraft;
    error: string | null;
    onChange: (draft: CompanionDraft) => void;
}) {
    const { coming } = draft;

    return (
        <section
            className="mt-6 rounded-md border border-border p-4"
            aria-labelledby={`companion-${companion.personId}`}
            data-test="companion"
        >
            <h2
                id={`companion-${companion.personId}`}
                className="font-display text-xl font-semibold"
            >
                {t('guest.companion.title', {
                    name: companion.bringerFirstName,
                })}
            </h2>
            <div className="mt-3 flex gap-3">
                <button
                    type="button"
                    aria-pressed={coming}
                    data-test="companion-yes"
                    onClick={() => onChange({ ...draft, coming: true })}
                    className={choiceClass(coming)}
                >
                    {t('guest.companion.yes')}
                </button>
                <button
                    type="button"
                    aria-pressed={!coming}
                    data-test="companion-no"
                    onClick={() => onChange({ ...draft, coming: false })}
                    className={choiceClass(!coming)}
                >
                    {t('guest.companion.no')}
                </button>
            </div>

            {coming && (
                <div className="mt-4 space-y-3">
                    <label className="block text-lg">
                        {t('guest.companion.firstName')}
                        <input
                            type="text"
                            required
                            maxLength={100}
                            autoComplete="off"
                            value={draft.first}
                            aria-invalid={error !== null}
                            data-test="companion-first-name"
                            onChange={(event) =>
                                onChange({
                                    ...draft,
                                    first: event.target.value,
                                })
                            }
                            className={fieldClass}
                        />
                    </label>
                    <label className="block text-lg">
                        {t('guest.companion.lastName')}
                        <input
                            type="text"
                            maxLength={100}
                            autoComplete="off"
                            value={draft.last}
                            data-test="companion-last-name"
                            onChange={(event) =>
                                onChange({ ...draft, last: event.target.value })
                            }
                            className={fieldClass}
                        />
                    </label>
                </div>
            )}

            {error && (
                <p
                    role="alert"
                    data-test="companion-error"
                    className="mt-3 text-lg text-destructive-foreground"
                >
                    {error}
                </p>
            )}
        </section>
    );
}
