import { usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t } from '@/guests/t';

type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;
type PickerProps = {
    guests?: { groupOptions: readonly Option[] };
};

/**
 * Groupes d'une personne **pas encore enregistrée** (tâche 24f) : les groupes du mariage en cases à cocher. Le choix reste
 * dans le formulaire et part avec « Enregistrer » : le serveur crée la personne et l'ajoute aux groupes dans la même
 * transaction (un groupe refusé annule tout). Une personne déjà enregistrée garde `PersonGroups`, qui agit tout de suite.
 * Chargé à la demande (`new-person-groups.tsx`) : le formulaire de création n'en a besoin qu'à l'ouverture.
 */
export default function GroupPicker({
    prefix,
    value,
    error,
    onChange,
}: {
    prefix: string;
    value: readonly string[];
    error?: string;
    onChange: (groupIds: string[]) => void;
}) {
    const options = usePage<PickerProps>().props.guests?.groupOptions ?? [];
    const toggle = (id: string, checked: boolean) =>
        onChange(
            checked ? [...value, id] : value.filter((chosen) => chosen !== id),
        );

    return (
        <fieldset className="min-w-0 space-y-2 border-t border-border pt-3">
            <legend className="text-sm font-medium">
                {t('guests.groups.title')}
            </legend>
            {options.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('guests.groups.noneYet')}
                </p>
            ) : (
                <>
                    <p className="text-xs text-muted-foreground">
                        {t('guests.groups.onSave')}
                    </p>
                    <ul className="flex flex-wrap gap-x-4 gap-y-1">
                        {options.map((group) => (
                            <li key={group.id} className="flex items-center">
                                <Checkbox
                                    id={`${prefix}-group-${group.id}`}
                                    checked={value.includes(group.id)}
                                    onCheckedChange={(checked) =>
                                        toggle(group.id, checked === true)
                                    }
                                    className="size-5"
                                />
                                <Label
                                    htmlFor={`${prefix}-group-${group.id}`}
                                    className="min-h-11 py-2 pl-2 md:min-h-8"
                                >
                                    {group.name}
                                </Label>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            <InputError message={error} role="alert" />
        </fieldset>
    );
}
