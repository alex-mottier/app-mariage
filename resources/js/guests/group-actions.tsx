import { router } from '@inertiajs/react';
import { UsersRound, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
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
import { add } from '@/routes/wedding/groups/people';

type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;

type Props = {
    slug: string;
    groups: readonly Option[];
    /** Les personnes sélectionnées, dans l'ordre de la liste. */
    personIds: readonly string[];
    onDone: () => void;
    onClear: () => void;
};

/**
 * Barre de la sélection (tâche 26, en tête de la liste et collante depuis la 26b : visible dès l'arrivée, même sans sélection) : nombre d'invités choisis, « Ajouter au groupe » et « Tout désélectionner ». Le
 * dialogue propose les groupes existants et « Nouveau groupe… » (création à la volée, avec la sélection). Le serveur refait
 * toutes les vérifications (`guests.edit`, droits du groupe) : un refus revient en message du formulaire.
 */
export function SelectionBar({
    slug,
    groups,
    personIds,
    onDone,
    onClear,
}: Props) {
    const count = personIds.length;

    return (
        <div
            role="region"
            aria-label={t('guests.selection.label')}
            data-test="selection-bar"
            className="sticky top-0 z-20 mb-4 flex flex-wrap items-center gap-2 rounded-lg border bg-card p-2 pl-4 shadow-md"
        >
            <p
                className={
                    count === 0
                        ? 'mr-auto text-sm text-muted-foreground'
                        : 'mr-auto text-sm font-medium'
                }
                role="status"
            >
                {count === 0
                    ? t('guests.selection.hint')
                    : count === 1
                      ? t('guests.selection.one')
                      : t('guests.selection.count', { count })}
            </p>
            <AddToGroupDialog
                slug={slug}
                groups={groups}
                personIds={personIds}
                onDone={onDone}
            />
            {count > 0 && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onClear}
                >
                    <X aria-hidden="true" />
                    {t('guests.selection.clear')}
                </Button>
            )}
        </div>
    );
}

function AddToGroupDialog({
    slug,
    groups,
    personIds,
    onDone,
}: Omit<Props, 'onClear'>) {
    const [open, setOpen] = useState(false);
    const [choice, setChoice] = useState(groups[0]?.id ?? NEW_GROUP);
    const [name, setName] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);
    const creating = choice === NEW_GROUP || groups.length === 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
            onError: (received: Record<string, string>) => setErrors(received),
            onSuccess: () => {
                setOpen(false);
                setName('');
                onDone();
            },
        };

        if (creating) {
            router.post(
                store.url(slug),
                { name, person_ids: [...personIds] },
                options,
            );
        } else {
            router.post(
                add.url({ wedding: slug, group: choice }),
                { person_ids: [...personIds] },
                options,
            );
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setErrors({});
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    size="sm"
                    disabled={personIds.length === 0}
                >
                    <UsersRound aria-hidden="true" />
                    {t('guests.group.add')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t('guests.group.title')}</DialogTitle>
                        <DialogDescription>
                            {t('guests.group.description')}
                        </DialogDescription>
                    </DialogHeader>
                    {groups.length > 0 && (
                        <div className="space-y-1.5">
                            <Label htmlFor="group-choice">
                                {t('guests.group.choose')}
                            </Label>
                            <Select value={choice} onValueChange={setChoice}>
                                <SelectTrigger id="group-choice">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {groups.map((group) => (
                                        <SelectItem
                                            key={group.id}
                                            value={group.id}
                                        >
                                            {group.name}
                                        </SelectItem>
                                    ))}
                                    <SelectItem value={NEW_GROUP}>
                                        {t('guests.group.new')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    {creating && (
                        <div className="space-y-1.5">
                            <Label htmlFor="group-name">
                                {t('guests.group.name')}
                            </Label>
                            <Input
                                id="group-name"
                                name="name"
                                value={name}
                                maxLength={80}
                                required
                                autoComplete="off"
                                aria-invalid={errors.name !== undefined}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                            />
                            <InputError message={errors.name} role="alert" />
                        </div>
                    )}
                    <InputError
                        message={errors.group ?? errors.person_ids}
                        role="alert"
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            {t('guests.group.cancel')}
                        </Button>
                        <Button type="submit" disabled={sending}>
                            {sending && <Spinner />}
                            {t('guests.group.submit')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
