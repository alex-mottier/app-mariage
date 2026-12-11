import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { t } from '@/guest/i18n';

type Companion = App.Domains.Guests.Public.Data.RsvpCompanionData;

const squash = (value: string) => value.replace(/\s+/g, ' ').trim();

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
 * (facultatif). Enregistre par son propre envoi (l’adresse vient du serveur, m122) ; la personne qui l’amène est un champ
 * du formulaire, le foyer vient de la session. Le parent le remonte (`key`) quand l’enregistré change : l’état repart de ce que le serveur a gardé. Texte brut, borné par `maxLength` (le serveur relit tout).
 */
export function CompanionForm({
    companion,
    url,
    onDirty,
}: {
    companion: Companion;
    url: string;
    onDirty: (personId: string, dirty: boolean) => void;
}) {
    const saved = companion.firstName !== null;
    const [coming, setComing] = useState(saved);
    const [first, setFirst] = useState(companion.firstName ?? '');
    const [last, setLast] = useState(companion.lastName ?? '');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const dirty =
        coming !== saved ||
        (coming &&
            (squash(first) !== (companion.firstName ?? '') ||
                squash(last) !== (companion.lastName ?? '')));
    const canSave = dirty && (!coming || squash(first) !== '');

    useEffect(() => {
        onDirty(companion.personId, dirty);

        return () => onDirty(companion.personId, false);
    }, [companion.personId, dirty, onDirty]);

    const save = () => {
        setError(null);
        router.post(
            url,
            {
                personId: companion.personId,
                coming,
                ...(coming ? { firstName: first, lastName: last } : {}),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => {
                    const reason = errors.companion;

                    setError(
                        reason === 'closed' || reason === 'full'
                            ? t(`guest.companion.error.${reason}`)
                            : reason === 'name' || errors.firstName
                              ? t('guest.companion.error.name')
                              : t('guest.companion.error.refused'),
                    );
                },
            },
        );
    };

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
                    onClick={() => setComing(true)}
                    className={choiceClass(coming)}
                >
                    {t('guest.companion.yes')}
                </button>
                <button
                    type="button"
                    aria-pressed={!coming}
                    data-test="companion-no"
                    onClick={() => setComing(false)}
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
                            value={first}
                            data-test="companion-first-name"
                            onChange={(event) => setFirst(event.target.value)}
                            className={fieldClass}
                        />
                    </label>
                    <label className="block text-lg">
                        {t('guest.companion.lastName')}
                        <input
                            type="text"
                            maxLength={100}
                            autoComplete="off"
                            value={last}
                            data-test="companion-last-name"
                            onChange={(event) => setLast(event.target.value)}
                            className={fieldClass}
                        />
                    </label>
                </div>
            )}

            {error && (
                <p
                    role="alert"
                    className="mt-3 text-lg text-destructive-foreground"
                >
                    {error}
                </p>
            )}

            {dirty && (
                <button
                    type="button"
                    disabled={processing || !canSave}
                    data-test="companion-save"
                    onClick={save}
                    className="mt-4 inline-flex min-h-14 w-full items-center justify-center rounded-md border border-primary px-5 text-lg font-semibold text-primary disabled:opacity-60"
                >
                    {coming
                        ? t('guest.companion.save')
                        : t('guest.companion.saveAlone')}
                </button>
            )}
        </section>
    );
}
