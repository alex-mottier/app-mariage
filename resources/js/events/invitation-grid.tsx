import { router, usePage } from '@inertiajs/react';
import { Checkbox } from '@/components/ui/checkbox';
import { t } from '@/events/t';
import { invite, uninvite } from '@/routes/wedding/events/groups';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Grid = App.Domains.Guests.Public.Data.EventInvitationGridData;

/** Compte lisible d'un groupe : « 12 personnes », « 1 personne », « Aucune personne ». */
export function peopleLabel(count: number): string {
    return count === 0
        ? t('events.grid.noPeople')
        : count === 1
          ? t('events.grid.onePerson')
          : t('events.grid.people', { count });
}

/**
 * « Qui est invité à quoi » (tâche 27b) : une ligne par groupe, une colonne par événement, une case à cocher à
 * l'intersection. Cocher convie le groupe à l'événement, décocher le retire (le serveur refait toutes les vérifications :
 * `events.manage`, mariage du contexte). Les exceptions par personne se posent dans la fiche du foyer (tâche 27c).
 */
export function InvitationGrid({ grid }: { grid: Grid }) {
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';

    const toggle = (eventId: string, groupId: string, checked: boolean) => {
        const route = { wedding: slug, event: eventId, group: groupId };
        const options = {
            preserveScroll: true,
            preserveState: true,
            only: ['invitations', 'errors'],
        };

        if (checked) {
            router.put(invite.url(route), {}, options);
        } else {
            router.delete(uninvite.url(route), options);
        }
    };

    return (
        <section aria-labelledby="invitation-grid-title" className="mt-10">
            <h2
                id="invitation-grid-title"
                className="mb-1 text-xl font-bold tracking-[-0.01em]"
            >
                {t('events.grid.title')}
            </h2>
            <p className="mb-4 max-w-[60ch] text-[0.9375rem] leading-relaxed text-muted-foreground">
                {t('events.grid.text')}
            </p>
            {grid.groups.length === 0 ? (
                <p className="rounded-md border border-dashed border-border p-4 text-[0.9375rem] text-muted-foreground">
                    {t('events.grid.noGroups')}
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse text-left text-[0.9375rem]">
                        <caption className="sr-only">
                            {t('events.grid.caption')}
                        </caption>
                        <thead>
                            <tr className="border-b border-border">
                                <th
                                    scope="col"
                                    className="py-2 pr-4 text-[0.6875rem] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
                                >
                                    {t('events.grid.group')}
                                </th>
                                {grid.events.map((event) => (
                                    <th
                                        key={event.id}
                                        scope="col"
                                        className="px-3 py-2 text-center font-medium"
                                    >
                                        {event.name}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {grid.groups.map((group) => {
                                const invited = grid.invited[group.id] ?? [];

                                return (
                                    <tr
                                        key={group.id}
                                        className="border-b border-border"
                                    >
                                        <th
                                            scope="row"
                                            className="py-2 pr-4 text-left font-medium"
                                        >
                                            {group.name}
                                            <span className="block text-[0.8125rem] font-normal text-muted-foreground tabular-nums">
                                                {peopleLabel(group.peopleCount)}
                                            </span>
                                        </th>
                                        {grid.events.map((event) => (
                                            <td
                                                key={event.id}
                                                className="px-3 py-2 text-center"
                                            >
                                                <Checkbox
                                                    checked={invited.includes(
                                                        event.id,
                                                    )}
                                                    onCheckedChange={(state) =>
                                                        toggle(
                                                            event.id,
                                                            group.id,
                                                            state === true,
                                                        )
                                                    }
                                                    aria-label={t(
                                                        'events.grid.cell',
                                                        {
                                                            group: group.name,
                                                            event: event.name,
                                                        },
                                                    )}
                                                    className="size-5 align-middle"
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
