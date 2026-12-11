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

type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;

/** Ce que l'invité a choisi : un groupe existant, ou le nom d'un groupe à créer. */
export type GroupChoice = { id: string } | { name: string };

/**
 * Les groupes d'une personne en pastilles, chacune avec son bouton de retrait (cible tactile de 44 px sur téléphone). Commun
 * à la fiche d'une personne enregistrée (`PersonGroups`, tâche 26b) et au formulaire d'une personne à créer (`GroupPicker`,
 * tâche 24f) : un seul aspect pour la même action. Des `type="button"` : aucun envoi du formulaire qui les contient.
 */
export function GroupChips({
    items,
    busy = false,
    onRemove,
}: {
    items: readonly { key: string; name: string; removeLabel: string }[];
    busy?: boolean;
    onRemove: (key: string) => void;
}) {
    if (items.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('guests.panel.noGroups')}
            </p>
        );
    }

    return (
        <ul className="flex flex-wrap gap-1.5">
            {items.map((item) => (
                <li
                    key={item.key}
                    className="flex items-center rounded-full border border-border bg-background pl-3 text-xs font-medium"
                >
                    {item.name}
                    <button
                        type="button"
                        disabled={busy}
                        aria-label={item.removeLabel}
                        onClick={() => onRemove(item.key)}
                        className="grid size-11 place-items-center rounded-full text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 md:size-8"
                    >
                        <X className="size-3.5" aria-hidden="true" />
                    </button>
                </li>
            ))}
        </ul>
    );
}

/**
 * Liste « Choisir un groupe » (les groupes du mariage, puis « Nouveau groupe… » qui ouvre le champ du nom) et bouton
 * « Ajouter ». `onSubmit` reçoit le choix et une fonction qui vide le contrôle (appelée tout de suite à la création, après la
 * réponse du serveur sur la fiche). Un groupe créé ainsi n'a ni événement ni droit.
 */
export function GroupAdder({
    idPrefix,
    label,
    available,
    busy = false,
    error,
    onSubmit,
}: {
    idPrefix: string;
    label: string;
    available: readonly Option[];
    busy?: boolean;
    error?: string;
    onSubmit: (choice: GroupChoice, reset: () => void) => void;
}) {
    const [choice, setChoice] = useState('');
    const [name, setName] = useState('');
    const creating = choice === NEW_GROUP;
    const canSubmit = creating ? name.trim() !== '' : choice !== '';

    const submit = () => {
        if (!canSubmit) {
            return;
        }

        onSubmit(creating ? { name } : { id: choice }, () => {
            setChoice('');
            setName('');
        });
    };

    return (
        <div className="space-y-2">
            <Label htmlFor={`${idPrefix}-choice`} className="sr-only">
                {label}
            </Label>
            <div className="flex gap-2">
                <Select value={choice} onValueChange={setChoice}>
                    <SelectTrigger
                        id={`${idPrefix}-choice`}
                        className="min-w-0 flex-1"
                    >
                        <SelectValue placeholder={t('guests.groups.choose')} />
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
                    id={`${idPrefix}-name`}
                    value={name}
                    maxLength={80}
                    autoComplete="off"
                    placeholder={t('guests.groups.name')}
                    aria-label={t('guests.groups.name')}
                    aria-invalid={error !== undefined}
                    onChange={(event) => setName(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            submit();
                        }
                    }}
                />
            )}
            <InputError message={error} role="alert" />
        </div>
    );
}
