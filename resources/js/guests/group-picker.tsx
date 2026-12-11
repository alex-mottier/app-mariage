import { usePage } from '@inertiajs/react';
import { GroupAdder, GroupChips } from '@/guests/group-controls';
import type { GroupChoice } from '@/guests/group-controls';
import { t } from '@/guests/t';

type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;
type PickerProps = {
    guests?: { groupOptions: readonly Option[] };
};

export type GroupSelection = {
    group_ids: string[];
    new_groups: string[];
};

const clean = (name: string) => name.replace(/\s+/g, ' ').trim();

/**
 * Groupes d'une personne **pas encore enregistrée** (tâche 24f) : le même contrôle que la fiche d'une personne enregistrée
 * (`PersonGroups`, tâche 26b) : liste « Choisir un groupe » avec « Nouveau groupe… », bouton « Ajouter », groupes choisis
 * en pastilles avec leur retrait (composants communs de `group-controls.tsx`). Seule différence : rien n'est appliqué avant
 * « Enregistrer ». Les groupes existants partent en `group_ids`, les noms des nouveaux en `new_groups` : le serveur les
 * crée (sans événement ni droit) dans la même transaction que la personne, et refuse un nom déjà pris. Fermer le formulaire
 * sans enregistrer ne crée rien. Chargé à la demande (`new-person-groups.tsx`).
 */
export default function GroupPicker({
    value,
    error,
    idPrefix,
    onChange,
}: {
    value: GroupSelection;
    error?: string;
    idPrefix: string;
    onChange: (selection: GroupSelection) => void;
}) {
    const options = usePage<PickerProps>().props.guests?.groupOptions ?? [];
    const available = options.filter(
        (option) => !value.group_ids.includes(option.id),
    );
    const items = [
        ...value.group_ids.flatMap((id) => {
            const name = options.find((option) => option.id === id)?.name;

            return name === undefined ? [] : [{ key: `id:${id}`, name }];
        }),
        ...value.new_groups.map((name) => ({ key: `new:${name}`, name })),
    ].map((item) => ({
        ...item,
        removeLabel: t('guests.groups.removeFromForm', { group: item.name }),
    }));

    const add = (choice: GroupChoice, reset: () => void) => {
        if ('id' in choice) {
            onChange({ ...value, group_ids: [...value.group_ids, choice.id] });
        } else {
            const name = clean(choice.name);

            if (
                !value.new_groups.some(
                    (chosen) => chosen.toLowerCase() === name.toLowerCase(),
                )
            ) {
                onChange({ ...value, new_groups: [...value.new_groups, name] });
            }
        }

        reset();
    };

    const remove = (key: string) =>
        onChange(
            key.startsWith('id:')
                ? {
                      ...value,
                      group_ids: value.group_ids.filter(
                          (id) => `id:${id}` !== key,
                      ),
                  }
                : {
                      ...value,
                      new_groups: value.new_groups.filter(
                          (name) => `new:${name}` !== key,
                      ),
                  },
        );

    return (
        <div
            role="group"
            aria-labelledby={`${idPrefix}-groups-title`}
            className="min-w-0 space-y-2 border-t border-border pt-3"
        >
            <p id={`${idPrefix}-groups-title`} className="text-sm font-medium">
                {t('guests.groups.title')}
            </p>
            <p className="text-xs text-muted-foreground">
                {t('guests.groups.onSave')}
            </p>
            <GroupChips items={items} onRemove={remove} />
            <GroupAdder
                idPrefix={`${idPrefix}-groups`}
                label={t('guests.groups.addLabelNew')}
                available={available}
                error={error}
                onSubmit={add}
            />
        </div>
    );
}
