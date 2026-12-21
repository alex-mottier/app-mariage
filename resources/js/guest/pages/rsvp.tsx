import { Head, Link, router } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';
import {
    CompanionForm,
    isDirty,
    savedDraft,
    type CompanionDraft,
} from '@/guest/companion-form';
import {
    asHealthCode,
    emptyHealth,
    healthEntries,
    healthProblems,
    touchedPeople,
    type HealthErrorCode,
    type HealthState,
} from '@/guest/health-draft';
import { joinFirstNames } from '@/guest/greeting';
import { t } from '@/guest/i18n';
import { NotYouButton } from '@/guest/not-you-button';
import { StepBoundary } from '@/guest/step-boundary';

// L’étape des allergies (34c) ne pèse que pour qui l’ouvre : chargée à la demande, avec son dictionnaire.
const HealthStep = lazy(() => import('@/guest/health-step'));

type Form = App.Domains.Guests.Public.Data.HouseholdRsvpData;
type Event = App.Domains.Core.Public.Data.EventData;

type Props = {
    wedding: App.Http.Data.GuestWeddingData;
    household: App.Domains.Guests.Public.Data.HouseholdGreetingData;
    form: Form;
    sent: boolean;
    routes: App.Http.Data.GuestRsvpRoutesData;
};

const keyOf = (personId: string, eventId: string) => `${personId}|${eventId}`;

/** « Oui » est proposé d’avance : seule une réponse enregistrée « non » commence à « non ». */
function savedChoices(form: Form): Record<string, boolean> {
    const choices: Record<string, boolean> = {};

    for (const person of form.people) {
        for (const answer of person.answers) {
            choices[keyOf(person.id, answer.eventId)] = answer.status !== 'no';
        }
    }

    return choices;
}

function formatDay(day: string): string {
    return new Intl.DateTimeFormat('fr-CH', { dateStyle: 'long' }).format(
        new Date(`${day}T12:00:00`),
    );
}

function eventWhen(event: Event): string | null {
    if (!event.startsAt) {
        return null;
    }

    const date = new Date(event.startsAt);

    return t('guest.programme.when', {
        day: new Intl.DateTimeFormat('fr-CH', { dateStyle: 'full' }).format(
            date,
        ),
        hour: new Intl.DateTimeFormat('fr-CH', { timeStyle: 'short' }).format(
            date,
        ),
    });
}

export default function Rsvp({ household, form, sent, routes }: Props) {
    // Les choix touchés par l’invité se superposent à ce qui est enregistré (« Oui » par défaut) : un accompagnant ajouté arrive
    // du serveur avec « Oui » proposé, sans perdre ce qui a été touché entre-temps.
    const [touched, setTouched] = useState<Record<string, boolean>>({});
    const [drafts, setDrafts] = useState<Record<string, CompanionDraft>>({});
    const [companionErrors, setCompanionErrors] = useState<
        Record<string, string>
    >({});
    const [health, setHealth] = useState<HealthState>(emptyHealth);
    const [healthErrors, setHealthErrors] = useState<
        Record<string, HealthErrorCode>
    >({});
    const [attempted, setAttempted] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const saved = savedChoices(form);
    const choiceOf = (key: string) => touched[key] ?? saved[key] ?? true;
    const draftOf = (companion: Form['companions'][number]) =>
        drafts[companion.personId] ?? savedDraft(companion);
    // Seuls les accompagnants touchés partent avec l’envoi ; sans rien changer, il reste deux gestes.
    const dirtyCompanions = form.companions.filter((companion) =>
        isDirty(companion, draftOf(companion)),
    );
    const healthForm = form.open ? form.health : null;
    const healthTouched = healthForm
        ? touchedPeople(form.people, health).length
        : 0;
    const changed =
        dirtyCompanions.length > 0 ||
        healthTouched > 0 ||
        Object.keys(touched).some(
            (key) => touched[key] !== (saved[key] ?? true),
        );
    const deadline = form.deadline ? formatDay(form.deadline) : null;

    const toggle = (key: string) =>
        setTouched((current) => ({
            ...current,
            [key]: !(current[key] ?? saved[key] ?? true),
        }));
    const send = () => {
        setError(null);
        setCompanionErrors({});
        setHealthErrors({});
        setAttempted([]);

        // Pas d’aller-retour pour une case oubliée : le serveur la refuserait, et chaque envoi d’allergies compte dans la limite du foyer.
        const problems = healthForm
            ? healthProblems(form.people, healthForm, health)
            : {};

        if (Object.keys(problems).length > 0) {
            setHealthErrors(problems);

            return;
        }

        const entries = healthForm
            ? healthEntries(form.people, healthForm, health)
            : [];

        // Un accompagnant qu’on retire n’a plus de réponse à envoyer.
        const removed = new Set(
            dirtyCompanions
                .filter((companion) => !draftOf(companion).coming)
                .map((companion) => companion.plusOneId),
        );
        router.post(
            routes.submit,
            {
                answers: form.people
                    .filter((person) => !removed.has(person.id))
                    .flatMap((person) =>
                        person.answers.map((answer) => ({
                            personId: person.id,
                            eventId: answer.eventId,
                            attending: choiceOf(
                                keyOf(person.id, answer.eventId),
                            ),
                        })),
                    ),
                ...(dirtyCompanions.length > 0
                    ? {
                          companions: dirtyCompanions.map((companion) => {
                              const draft = draftOf(companion);

                              return {
                                  personId: companion.personId,
                                  coming: draft.coming,
                                  ...(draft.coming
                                      ? {
                                            firstName: draft.first,
                                            lastName: draft.last,
                                        }
                                      : {}),
                              };
                          }),
                      }
                    : {}),
                ...(entries.length > 0 ? { health: entries } : {}),
            },
            {
                preserveScroll: true,
                // Un 429 (limite par foyer) n’ouvre pas la page d’erreur brute d’Inertia : un message, et la saisie reste là.
                onHttpException: (response) => {
                    if (response.status === 429) {
                        setError(t('guest.rsvp.error.rateLimited'));

                        return false;
                    }
                },
                // L’envoi a réussi : l’étape repart vide (les valeurs ne restent pas dans le navigateur) et les cases décochées.
                onSuccess: () => setHealth(emptyHealth),
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => {
                    // Un refus d’accompagnant s’affiche sur son champ ; le reste (date limite, refus général), en haut.
                    const fields: Record<string, string> = {};

                    dirtyCompanions.forEach((companion, index) => {
                        const reason =
                            errors[`companions.${companion.personId}`];
                        const invalid =
                            errors[`companions.${index}.firstName`] ||
                            errors[`companions.${index}.lastName`];

                        if (reason === 'full') {
                            fields[companion.personId] = t(
                                'guest.companion.error.full',
                            );
                        } else if (reason === 'name' || invalid) {
                            fields[companion.personId] = t(
                                'guest.companion.error.name',
                            );
                        } else if (reason) {
                            fields[companion.personId] = t(
                                'guest.companion.error.refused',
                            );
                        }
                    });

                    setCompanionErrors(fields);

                    // Un refus d’allergie s’affiche sur la personne : `health.<id>` (motif) ou `health.<n>.…` (forme du champ).
                    const refused: Record<string, HealthErrorCode> = {};

                    entries.forEach((entry, index) => {
                        const code =
                            asHealthCode(errors[`health.${entry.personId}`]) ??
                            (Object.keys(errors).some((key) =>
                                key.startsWith(`health.${index}.`),
                            )
                                ? 'health_refused'
                                : null);

                        if (code) {
                            refused[entry.personId] = code;
                        }
                    });

                    setHealthErrors(refused);
                    // Refus partiel : l'écran dit ce qui est enregistré et ce qui est refusé (A1).
                    setAttempted(
                        Object.keys(refused).length > 0
                            ? entries
                                  .filter((entry) => entry.allergies !== null)
                                  .map((entry) => entry.personId)
                            : [],
                    );

                    if (
                        Object.keys(fields).length === 0 &&
                        Object.keys(refused).length === 0
                    ) {
                        setError(
                            errors.answers === 'closed'
                                ? t('guest.rsvp.error.closed')
                                : t('guest.rsvp.error.refused'),
                        );
                    }
                },
            },
        );
    };

    return (
        <>
            <Head title={t('guest.rsvp.title')} />
            <h1 className="font-display text-2xl font-semibold">
                {t('guest.rsvp.title')}
            </h1>
            <div className="mt-4 border-b border-border pb-4">
                <p className="text-lg" data-test="rsvp-household">
                    {t('guest.rsvp.for', {
                        names: joinFirstNames(household.firstNames),
                    })}
                </p>
                <NotYouButton url={routes.forget} />
            </div>

            {sent && (
                <p
                    role="status"
                    className="mt-6 rounded-md bg-secondary p-4 text-lg"
                >
                    {t('guest.rsvp.sent')}
                </p>
            )}
            {error && (
                <p
                    role="alert"
                    className="mt-6 rounded-md border border-destructive p-4 text-lg text-destructive-foreground"
                >
                    {error}
                </p>
            )}

            {form.open ? (
                <p className="mt-4 text-lg text-muted-foreground">
                    {deadline
                        ? t('guest.rsvp.intro.deadline', { day: deadline })
                        : t('guest.rsvp.intro')}
                </p>
            ) : (
                <p className="mt-4 text-lg" role="status">
                    {t('guest.rsvp.closed')}
                </p>
            )}

            {form.open &&
                form.companions.map((companion) => (
                    <CompanionForm
                        key={companion.personId}
                        companion={companion}
                        draft={draftOf(companion)}
                        error={companionErrors[companion.personId] ?? null}
                        onChange={(draft) =>
                            setDrafts((current) => ({
                                ...current,
                                [companion.personId]: draft,
                            }))
                        }
                    />
                ))}

            {form.events.map((event) => (
                <section
                    key={event.id}
                    className="mt-8"
                    aria-labelledby={`event-${event.id}`}
                >
                    <h2
                        id={`event-${event.id}`}
                        className="font-display text-xl font-semibold"
                    >
                        {event.name}
                    </h2>
                    {eventWhen(event) && (
                        <p className="text-lg text-muted-foreground">
                            {eventWhen(event)}
                        </p>
                    )}
                    <ul className="mt-3 space-y-3">
                        {form.people
                            .filter((person) =>
                                person.answers.some(
                                    (answer) => answer.eventId === event.id,
                                ),
                            )
                            .map((person) => {
                                const attending = choiceOf(
                                    keyOf(person.id, event.id),
                                );

                                return (
                                    <li key={person.id}>
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-checked={attending}
                                            disabled={!form.open}
                                            data-test="rsvp-toggle"
                                            onClick={() =>
                                                toggle(
                                                    keyOf(person.id, event.id),
                                                )
                                            }
                                            className={`flex min-h-14 w-full items-center justify-between rounded-md border px-4 text-left text-lg ${
                                                attending
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-input bg-background text-foreground'
                                            }`}
                                        >
                                            <span>{person.firstName}</span>
                                            <span className="font-semibold">
                                                {attending
                                                    ? t('guest.rsvp.yes')
                                                    : t('guest.rsvp.no')}
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                    </ul>
                </section>
            ))}

            {healthForm && form.people.length > 0 && (
                <StepBoundary message={t('guest.rsvp.health.loadError')}>
                    <Suspense fallback={null}>
                        <HealthStep
                            people={form.people}
                            health={healthForm}
                            state={health}
                            errors={healthErrors}
                            attempted={attempted}
                            onChange={setHealth}
                        />
                    </Suspense>
                </StepBoundary>
            )}

            {form.open ? (
                <button
                    type="button"
                    disabled={processing}
                    data-test="rsvp-send"
                    onClick={send}
                    className="mt-10 inline-flex min-h-14 w-full items-center justify-center rounded-md bg-primary px-5 text-lg font-semibold text-primary-foreground disabled:opacity-60"
                >
                    {changed || sent
                        ? t('guest.rsvp.send')
                        : t('guest.rsvp.sendAll')}
                </button>
            ) : null}
            <Link
                href={routes.home}
                className="mt-6 inline-flex min-h-12 items-center text-lg underline underline-offset-4"
            >
                {t('guest.rsvp.back')}
            </Link>
        </>
    );
}
