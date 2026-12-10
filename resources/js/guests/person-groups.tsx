import { router, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { NEW_GROUP } from '@/guests/groups';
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
    const [choice, setChoice] = useState('');
    const [name, setName] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState(false);
    const creating = choice === NEW_GROUP;
    const canSubmit = creating ? name.trim() !== '' : choice !== '';

    const request = {
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setDone(false);
        },
        onFinish: () => setBusy(false),
        onError: (received: Record<string, string>) => setErrors(received),
        onSuccess: () => {
            setDone(true);
            setErrors({});
            setChoice('');
            setName('');
        },
    };

    const submit = () => {
        if (!canSubmit) {
            return;
        }

        const body = { person_ids: [member.id] };

        if (creating) {
            router.post(store.url(slug), { ...body, name }, request);
        } else {
            router.post(
                add.url({ wedding: slug, group: choice }),
                body,
                request,
            );
        }
    };

    const id = (field: string) => `person-groups-${member.id}-${field}`;

    return (
        <div
            role="group"
            aria-labelledby={id('title')}
            className="min-w-0 space-y-2 border-t border-border pt-3"
        >
            <p id={id('title')} className="text-sm font-medium">
                {t('guests.groups.title')}
            </p>
            <p className="text-xs text-muted-foreground">
                {t('guests.groups.immediate')}
            </p>
            {member.groups.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('guests.panel.noGroups')}
                </p>
            ) : (
                <ul className="flex flex-wrap gap-1.5">
                    {member.groups.map((group) => (
                        <li
                            key={group.id}
                            className="flex items-center rounded-full border border-border bg-background pl-3 text-xs font-medium"
                        >
                            {group.name}
                            <button
                                type="button"
                                disabled={busy}
                                aria-label={t('guests.groups.remove', {
                                    person,
                                    group: group.name,
                                })}
                                onClick={() =>
                                    router.delete(
                                        remove.url({
                                            wedding: slug,
                                            group: group.id,
                                            person: member.id,
                                        }),
                                        request,
                                    )
                                }
                                className="grid size-11 place-items-center rounded-full text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 md:size-8"
                            >
                                <X className="size-3.5" aria-hidden="true" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="space-y-2">
                <Label htmlFor={id('choice')} className="sr-only">
                    {t('guests.groups.addLabel', { person })}
                </Label>
                <div className="flex gap-2">
                    <Select value={choice} onValueChange={setChoice}>
                        <SelectTrigger
                            id={id('choice')}
                            className="min-w-0 flex-1"
                        >
                            <SelectValue
                                placeholder={t('guests.groups.choose')}
                            />
                        </SelectTrigger>
                        <SelectContent>
                            {available.map((group) => (
                                <SelectItem key={group.id} value={group.id}>
                                    {group.name}
                                </SelectItem>
                            ))}
                            <SelectItem value={NEW_GROUP}>
                                {t('guests.group.new')}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy || !canSubmit}
                        onClick={submit}
                    >
                        {busy && <Spinner />}
                        {t('guests.groups.submit')}
                    </Button>
                </div>
                {creating && (
                    <Input
                        id={id('name')}
                        value={name}
                        maxLength={80}
                        autoComplete="off"
                        placeholder={t('guests.groups.name')}
                        aria-label={t('guests.groups.name')}
                        aria-invalid={errors.name !== undefined}
                        onChange={(event) => setName(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                submit();
                            }
                        }}
                    />
                )}
                <InputError
                    message={errors.name ?? errors.group ?? errors.person_ids}
                    role="alert"
                />
            </div>
            <p role="status" className="text-xs text-muted-foreground">
                {done ? t('guests.groups.updated') : ''}
            </p>
        </div>
    );
}
