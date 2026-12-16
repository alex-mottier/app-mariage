import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    GroupAdder,
    GroupChips,
    type GroupChoice,
} from '@/guests/group-controls';
import { groupRefusal, onGone } from '@/guests/group-refusal';
import { t } from '@/guests/t';
import { store } from '@/routes/wedding/groups';
import { add, remove } from '@/routes/wedding/groups/people';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Member = App.Domains.Guests.Public.Data.HouseholdMemberData;
type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;
type GroupsProps = {
    guests?: { groupOptions: readonly Option[] };
};

const fullName = (member: Member) =>
    [member.firstName, member.lastName].filter(Boolean).join(' ');

/**
 * Groupes d'une personne dans sa fiche du panneau foyer (tâche 26b) : ses groupes avec retrait, puis un champ pour
 * l'ajouter à un groupe existant ou à un nouveau. Réutilise les routes de la tâche 26 (créer, ajouter, retirer) : mêmes
 * droits (`guests.edit`, et `team.manage` pour un groupe porteur de droits, refusé par le serveur) et même limite de
 * débit. Contrairement aux champs de la fiche, ces contrôles agissent tout de suite (sans « Enregistrer ») : le bloc le
 * dit, et confirme chaque changement. Ce sont des boutons `type="button"` : aucun formulaire imbriqué, aucun envoi du
 * formulaire de la personne. Chaque action recharge la page : l'état affiché vient du serveur.
 */
export function PersonGroups({ member }: { member: Member }) {
    const { url, props } = usePage<GroupsProps>();
    const options = props.guests?.groupOptions ?? [];
    const slug = currentWeddingSlug(url) ?? '';
    const person = fullName(member);
    const available = options.filter(
        (option) => !member.groups.some((group) => group.id === option.id),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState(false);

    const request = (reset?: () => void) => ({
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setDone(false);
        },
        onFinish: () => setBusy(false),
        onError: (received: Record<string, string>) => setErrors(received),
        onHttpException: onGone(setErrors),
        onSuccess: () => {
            setDone(true);
            setErrors({});
            reset?.();
        },
    });

    const submit = (choice: GroupChoice, reset: () => void) => {
        const body = { person_ids: [member.id] };

        if ('name' in choice) {
            router.post(
                store.url(slug),
                { ...body, name: choice.name },
                request(reset),
            );
        } else {
            router.post(
                add.url({ wedding: slug, group: choice.id }),
                body,
                request(reset),
            );
        }
    };

    return (
        <div
            role="group"
            aria-labelledby={`person-groups-${member.id}-title`}
            className="min-w-0 space-y-2 border-t border-border pt-3"
        >
            <p
                id={`person-groups-${member.id}-title`}
                className="text-sm font-medium"
            >
                {t('guests.groups.title')}
            </p>
            <p className="text-xs text-muted-foreground">
                {t('guests.groups.immediate')}
            </p>
            <GroupChips
                busy={busy}
                items={member.groups.map((group) => ({
                    key: group.id,
                    name: group.name,
                    removeLabel: t('guests.groups.remove', {
                        person,
                        group: group.name,
                    }),
                }))}
                onRemove={(group) =>
                    router.delete(
                        remove.url({
                            wedding: slug,
                            group,
                            person: member.id,
                        }),
                        request(),
                    )
                }
            />
            <GroupAdder
                idPrefix={`person-groups-${member.id}`}
                label={t('guests.groups.addLabel', { person })}
                available={available}
                busy={busy}
                error={errors.name ?? groupRefusal(errors)}
                onSubmit={submit}
            />
            <p role="status" className="text-xs text-muted-foreground">
                {done ? t('guests.groups.updated') : ''}
            </p>
        </div>
    );
}
