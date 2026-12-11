import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatWallTime } from '@/events/event-form';
import { t } from '@/guests/t';
import { clear, except } from '@/routes/wedding/events/people';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Household = App.Domains.Guests.Public.Data.HouseholdData;
type Member = Pick<
    App.Domains.Guests.Public.Data.HouseholdMemberData,
    'id' | 'firstName' | 'lastName'
>;
type Person = App.Domains.Guests.Public.Data.PersonData;
type HouseholdEvents = App.Domains.Guests.Public.Data.HouseholdEventsData;
type EventsProps = { householdEvents: HouseholdEvents | null };
type PersonEventsProps = { personEvents: HouseholdEvents | null };

/** Ce qu'une personne reçoit pour un événement : par son groupe, ou par une exception posée sur elle. */
export type EventStatus =
    | 'invited'
    | 'notInvited'
    | 'exceptionInvited'
    | 'exceptionNotInvited';

export function statusOf(
    data: HouseholdEvents,
    personId: string,
    eventId: string,
): EventStatus {
    const exception = data.exceptions.find(
        (row) => row.personId === personId && row.eventId === eventId,
    );

    if (exception !== undefined) {
        return exception.invited ? 'exceptionInvited' : 'exceptionNotInvited';
    }

    return (data.eventIdsByPerson[personId] ?? []).includes(eventId)
        ? 'invited'
        : 'notInvited';
}

/**
 * Section « Événements » du panneau d'un foyer (tâche 27c) : pour chaque personne, les événements qu'elle reçoit par ses
 * groupes et ses exceptions, et le moyen d'en poser une (invitée en plus, pas invitée) ou de la retirer. L'état vient de la
 * prop `householdEvents` (`null` sans `events.manage` : rien n'est affiché) ; le serveur refait les vérifications.
 */
export function HouseholdEventsSection({
    household,
}: {
    household: Household;
}) {
    const { householdEvents } = usePage<EventsProps>().props;

    return (
        <EventsSection
            id="household-events"
            events={householdEvents}
            members={household.members}
            returnTo={{ household: household.id }}
        />
    );
}

/**
 * Section « Événements » de la fiche d'une personne (tâche 24d) : les mêmes lignes et les mêmes routes, pour elle seule. L'état
 * vient de la prop `personEvents` (`null` sans `events.manage`, ou pour une personne sans foyer : rien n'est affiché). Après une
 * écriture, le serveur rouvre la fiche de la personne (`person_panel`).
 */
export function PersonEventsSection({ person }: { person: Person }) {
    const { personEvents } = usePage<PersonEventsProps>().props;

    return (
        <EventsSection
            id="person-events"
            events={personEvents}
            members={[person]}
            returnTo={{ person_panel: true }}
        />
    );
}

function EventsSection({
    id,
    events: householdEvents,
    members,
    returnTo,
}: {
    id: string;
    events: HouseholdEvents | null | undefined;
    members: readonly Member[];
    returnTo: Record<string, string | boolean>;
}) {
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [busy, setBusy] = useState(false);

    if (householdEvents === null || householdEvents === undefined) {
        return null;
    }

    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const route = (eventId: string, personId: string) => ({
        wedding: slug,
        event: eventId,
        person: personId,
    });

    return (
        <section className="space-y-3" aria-labelledby={id}>
            <h3 id={id} className="text-sm font-semibold">
                {t('guests.events.title')}
            </h3>
            {householdEvents.events.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('guests.events.none')}
                </p>
            ) : (
                <>
                    <p className="text-xs text-muted-foreground">
                        {t('guests.events.hint')}
                    </p>
                    {members.map((member) => (
                        <MemberEvents
                            key={member.id}
                            member={member}
                            data={householdEvents}
                            busy={busy}
                            onSet={(eventId, invited) =>
                                router.put(
                                    except.url(route(eventId, member.id)),
                                    { ...returnTo, invited },
                                    options,
                                )
                            }
                            onClear={(eventId) =>
                                router.delete(
                                    clear.url(route(eventId, member.id)),
                                    { ...options, data: returnTo },
                                )
                            }
                        />
                    ))}
                </>
            )}
        </section>
    );
}

function MemberEvents({
    member,
    data,
    busy,
    onSet,
    onClear,
}: {
    member: Member;
    data: HouseholdEvents;
    busy: boolean;
    onSet: (eventId: string, invited: boolean) => void;
    onClear: (eventId: string) => void;
}) {
    const name = [member.firstName, member.lastName].filter(Boolean).join(' ');

    return (
        <div
            role="group"
            aria-label={name}
            className="rounded-lg border border-border p-3"
        >
            <p className="mb-1 text-xs font-medium text-muted-foreground">
                {name}
            </p>
            <ul className="divide-y divide-border">
                {data.events.map((event) => {
                    const status = statusOf(data, member.id, event.id);
                    const isException = status.startsWith('exception');
                    const invited =
                        status === 'invited' || status === 'exceptionInvited';
                    // Une exception l'emporte sur le groupe : le groupe a donc l'état contraire (l'interface ne pose
                    // jamais une exception identique à son groupe).
                    const groupInvites = !invited;
                    const action = isException
                        ? groupInvites
                            ? 'clearReinvite'
                            : 'clearRemove'
                        : invited
                          ? 'remove'
                          : 'add';

                    return (
                        <li
                            key={event.id}
                            className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-2"
                        >
                            <span className="min-w-[11rem] flex-1 text-sm">
                                <span className="block truncate font-medium">
                                    {event.name}
                                </span>
                                <span className="mt-0.5 block text-xs text-muted-foreground">
                                    {event.startsAt !== null &&
                                        `${formatWallTime(event.startsAt)} · `}
                                    <Badge
                                        variant={
                                            invited ? 'secondary' : 'outline'
                                        }
                                        className={
                                            invited
                                                ? undefined
                                                : 'border-transparent bg-muted text-muted-foreground'
                                        }
                                    >
                                        {t(`guests.events.status.${status}`)}
                                    </Badge>
                                    {isException && (
                                        <span className="mt-0.5 block">
                                            {t(
                                                groupInvites
                                                    ? 'guests.events.group.invited'
                                                    : 'guests.events.group.notInvited',
                                            )}
                                        </span>
                                    )}
                                </span>
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={busy}
                                className="shrink-0 max-sm:h-11"
                                aria-label={t(`guests.events.label.${action}`, {
                                    person: member.firstName,
                                    event: event.name,
                                })}
                                onClick={() =>
                                    action === 'clearReinvite' ||
                                    action === 'clearRemove'
                                        ? onClear(event.id)
                                        : onSet(event.id, action === 'add')
                                }
                            >
                                {t(`guests.events.action.${action}`)}
                            </Button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
