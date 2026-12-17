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
import { cn } from '@/lib/utils';
import { groupRefusal, onGone } from '@/guests/group-refusal';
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
 * Barre de la sélection (tâche 26, en tête de la liste et collante depuis la 26b). Sur ordinateur : toujours visible,
 * avec l'invitation à cocher quand rien n'est choisi, nombre, « Ajouter au groupe » et « Tout désélectionner ». Sur
 * téléphone : absente sans sélection (le bouton « Sélectionner » des filtres ouvre le mode) ; avec une sélection, une
 * seule ligne : ✕ (44 px), le nombre annoncé, puis « Ajouter au groupe » qui passe en icône (nom accessible gardé) quand
 * la barre est trop étroite, sans jamais passer à la ligne. Sur ordinateur avec une fiche ouverte la barre est étroite aussi :
 * le texte du nombre se coupe en premier (jamais un bouton) et « Tout désélectionner » passe en icône sous 30 rem. Le dialogue propose les groupes existants et « Nouveau
 * groupe… » (création à la volée, avec la sélection). Le serveur refait toutes les vérifications (`guests.edit`, droits
 * du groupe) : un refus revient en message du formulaire.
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
            className={cn(
                '@container sticky top-0 z-20 mb-4 flex-nowrap items-center gap-2 rounded-lg border bg-card p-2 shadow-md md:flex md:pl-4',
                count === 0 ? 'hidden' : 'flex',
            )}
        >
            <p
                className={cn(
                    'mr-auto min-w-0 flex-1 truncate text-sm',
                    count === 0 ? 'text-muted-foreground' : 'font-medium',
                )}
                role="status"
            >
                {count === 0 ? (
                    t('guests.selection.hint')
                ) : (
                    <>
                        <span className="md:hidden">
                            {count === 1
                                ? t('guests.selection.oneShort')
                                : t('guests.selection.countShort', { count })}
                        </span>
                        <span className="hidden md:inline">
                            {count === 1
                                ? t('guests.selection.one')
                                : t('guests.selection.count', { count })}
                        </span>
                    </>
                )}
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
                    className="shrink-0 px-2 max-md:order-first max-md:size-11 max-md:px-0 @min-[30rem]:px-3"
                    onClick={onClear}
                >
                    <X aria-hidden="true" />
                    <span className="sr-only @min-[30rem]:not-sr-only">
                        {t('guests.selection.clear')}
                    </span>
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
            onHttpException: onGone(setErrors),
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
                    className="shrink-0 max-md:h-11 max-md:min-w-11"
                    disabled={personIds.length === 0}
                >
                    <UsersRound aria-hidden="true" />
                    <span className="sr-only @min-[20rem]:not-sr-only">
                        {t('guests.group.add')}
                    </span>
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
                    <InputError message={groupRefusal(errors)} role="alert" />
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
