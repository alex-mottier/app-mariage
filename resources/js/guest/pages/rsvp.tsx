import { Head, Link, router } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { CompanionForm } from '@/guest/companion-form';
import { joinFirstNames } from '@/guest/greeting';
import { t } from '@/guest/i18n';
import { NotYouButton } from '@/guest/not-you-button';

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
    const [pending, setPending] = useState<Record<string, boolean>>({});
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const saved = savedChoices(form);
    const choiceOf = (key: string) => touched[key] ?? saved[key] ?? true;
    const changed = Object.keys(touched).some(
        (key) => touched[key] !== (saved[key] ?? true),
    );
    const deadline = form.deadline ? formatDay(form.deadline) : null;
    const companionPending = Object.values(pending).some(Boolean);

    const toggle = (key: string) =>
        setTouched((current) => ({
            ...current,
            [key]: !(current[key] ?? saved[key] ?? true),
        }));
    const setCompanionPending = useCallback(
        (personId: string, dirty: boolean) =>
            setPending((current) =>
                current[personId] === dirty
                    ? current
                    : { ...current, [personId]: dirty },
            ),
        [],
    );

    const send = () => {
        setError(null);
        router.post(
            routes.submit,
            {
                answers: form.people.flatMap((person) =>
                    person.answers.map((answer) => ({
                        personId: person.id,
                        eventId: answer.eventId,
                        attending: choiceOf(keyOf(person.id, answer.eventId)),
                    })),
                ),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) =>
                    setError(
                        errors.answers === 'closed'
                            ? t('guest.rsvp.error.closed')
                            : t('guest.rsvp.error.refused'),
                    ),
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
                        key={`${companion.personId}|${companion.firstName ?? ''}|${companion.lastName ?? ''}`}
                        companion={companion}
                        url={routes.companion}
                        onDirty={setCompanionPending}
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

            {form.open ? (
                <button
                    type="button"
                    disabled={processing || companionPending}
                    data-test="rsvp-send"
                    onClick={send}
                    className="mt-10 inline-flex min-h-14 w-full items-center justify-center rounded-md bg-primary px-5 text-lg font-semibold text-primary-foreground disabled:opacity-60"
                >
                    {changed || sent
                        ? t('guest.rsvp.send')
                        : t('guest.rsvp.sendAll')}
                </button>
            ) : null}
            {form.open && companionPending && (
                <p className="mt-3 text-lg text-muted-foreground" role="status">
                    {t('guest.companion.pending')}
                </p>
            )}

            <Link
                href={routes.home}
                className="mt-6 inline-flex min-h-12 items-center text-lg underline underline-offset-4"
            >
                {t('guest.rsvp.back')}
            </Link>
        </>
    );
}
