import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2, X } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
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
import {
    blankHousehold,
    blankMember,
    canAddMember,
    fieldsOf,
    payloadOf,
    withoutMember,
    type HouseholdFields,
    type MemberFields,
} from '@/guests/household-form';
import {
    CopyInvitationLinkButton,
    InvitationLinkSection,
} from '@/guests/invitation-link';
import { HouseholdEventsSection } from '@/guests/household-events';
import { t } from '@/guests/t';
import { destroy, store, update } from '@/routes/wedding/households';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Household = App.Domains.Guests.Public.Data.HouseholdData;
type PanelProps = {
    household: Household | null;
    canEdit: boolean;
};

export const FORM_ID = 'household-form';

/**
 * Fiche d'un foyer en panneau (`?panel=household:<id>`, ou `?panel=household` pour un foyer neuf, tâche 24b). Les données
 * viennent de la prop `household` (DTO chargé par `ShowHousehold` seulement quand le panneau est demandé). Sans le droit
 * `guests.edit` (`canEdit`) la fiche est en lecture seule ; le serveur refuse de toute façon l'écriture (403).
 */
export function HouseholdPanel({ id }: { id: string | null }) {
    const { household, canEdit } = usePage<PanelProps>().props;

    if (id === null && !canEdit) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('guests.panel.readOnly')}
            </p>
        );
    }

    if (id !== null && household?.id !== id) {
        return (
            <p
                className="flex items-center gap-2 text-sm text-muted-foreground"
                role="status"
            >
                <Spinner />
                {t('guests.panel.loading')}
            </p>
        );
    }

    return canEdit ? (
        <div className="space-y-6">
            <HouseholdForm key={id ?? 'new'} household={household} />
            {household !== null && (
                <HouseholdEventsSection household={household} />
            )}
            {household !== null && (
                <InvitationLinkSection householdId={household.id} />
            )}
        </div>
    ) : (
        household && <HouseholdReadOnly household={household} />
    );
}

function HouseholdForm({ household }: { household: Household | null }) {
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const [fields, setFields] = useState<HouseholdFields>(
        household === null ? blankHousehold() : fieldsOf(household),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const setMember = (index: number, change: Partial<MemberFields>) =>
        setFields((current) => ({
            ...current,
            members: current.members.map((member, at) =>
                at === index ? { ...member, ...change } : member,
            ),
        }));

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (received: Record<string, string>) => setErrors(received),
            onSuccess: () => setErrors({}),
        };
        const body = payloadOf(fields) as Record<string, never>;

        if (household === null) {
            router.post(store.url(slug), body, options);
        } else {
            router.put(
                update.url({ wedding: slug, household: household.id }),
                body,
                options,
            );
        }
    };

    return (
        <form
            id={FORM_ID}
            onSubmit={submit}
            className="space-y-6"
            aria-busy={processing}
        >
            <fieldset className="space-y-3">
                <legend className="mb-1 text-sm font-semibold">
                    {t('guests.panel.contact')}
                </legend>
                <p className="text-xs text-muted-foreground">
                    {t('guests.panel.contactHint')}
                </p>
                <Field
                    id="household-name"
                    label={t('guests.field.name')}
                    error={errors.name}
                >
                    <Input
                        id="household-name"
                        value={fields.name}
                        required
                        maxLength={120}
                        autoComplete="off"
                        aria-invalid={errors.name !== undefined}
                        onChange={(event) =>
                            setFields({ ...fields, name: event.target.value })
                        }
                    />
                </Field>
                <Field
                    id="household-email"
                    label={t('guests.field.email')}
                    error={errors.email}
                >
                    <Input
                        id="household-email"
                        type="email"
                        value={fields.email}
                        maxLength={254}
                        autoComplete="off"
                        aria-invalid={errors.email !== undefined}
                        onChange={(event) =>
                            setFields({ ...fields, email: event.target.value })
                        }
                    />
                </Field>
                <Field
                    id="household-phone"
                    label={t('guests.field.phone')}
                    error={errors.phone}
                >
                    <Input
                        id="household-phone"
                        type="tel"
                        value={fields.phone}
                        maxLength={32}
                        autoComplete="off"
                        aria-invalid={errors.phone !== undefined}
                        onChange={(event) =>
                            setFields({ ...fields, phone: event.target.value })
                        }
                    />
                </Field>
            </fieldset>

            <section className="space-y-3" aria-labelledby="household-members">
                <h3 id="household-members" className="text-sm font-semibold">
                    {t('guests.panel.members')}
                </h3>
                <InputError message={errors.members} role="alert" />
                {fields.members.map((member, index) => (
                    <MemberFieldset
                        key={member.id ?? `new-${index}`}
                        index={index}
                        member={member}
                        errors={errors}
                        canRemove={fields.members.length > 1}
                        onChange={(change) => setMember(index, change)}
                        onRemove={() =>
                            setFields((current) =>
                                withoutMember(current, index),
                            )
                        }
                    />
                ))}
                {canAddMember(fields) && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() =>
                            setFields((current) => ({
                                ...current,
                                members: [...current.members, blankMember()],
                            }))
                        }
                    >
                        <Plus aria-hidden="true" />
                        {t('guests.member.add')}
                    </Button>
                )}
            </section>

            {household !== null && (
                <section
                    className="space-y-2"
                    aria-labelledby="household-groups"
                >
                    <h3 id="household-groups" className="text-sm font-semibold">
                        {t('guests.panel.groups')}
                    </h3>
                    {household.groups.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('guests.panel.noGroups')}
                        </p>
                    ) : (
                        <ul className="flex flex-wrap gap-1.5">
                            {household.groups.map((group) => (
                                <li key={group.id}>
                                    <Badge variant="outline">
                                        {group.name}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}
        </form>
    );
}

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} id={`${id}-error`} role="alert" />
        </div>
    );
}

type MemberProps = {
    index: number;
    member: MemberFields;
    errors: Record<string, string>;
    canRemove: boolean;
    onChange: (change: Partial<MemberFields>) => void;
    onRemove: () => void;
};

function MemberFieldset({
    index,
    member,
    errors,
    canRemove,
    onChange,
    onRemove,
}: MemberProps) {
    const error = (field: string) => errors[`members.${index}.${field}`];
    const label = t('guests.member.label', { n: index + 1 });
    const id = (field: string) => `member-${index}-${field}`;

    return (
        <fieldset className="space-y-3 rounded-lg border border-border p-3">
            <legend className="px-1 text-xs font-medium text-muted-foreground">
                {label}
            </legend>
            <div className="grid grid-cols-2 gap-3">
                <Field
                    id={id('first')}
                    label={t('guests.field.firstName')}
                    error={error('first_name')}
                >
                    <Input
                        id={id('first')}
                        value={member.first_name}
                        required
                        maxLength={100}
                        autoComplete="off"
                        aria-invalid={error('first_name') !== undefined}
                        onChange={(event) =>
                            onChange({ first_name: event.target.value })
                        }
                    />
                </Field>
                <Field
                    id={id('last')}
                    label={t('guests.field.lastName')}
                    error={error('last_name')}
                >
                    <Input
                        id={id('last')}
                        value={member.last_name}
                        maxLength={100}
                        autoComplete="off"
                        aria-invalid={error('last_name') !== undefined}
                        onChange={(event) =>
                            onChange({ last_name: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                id={id('kind')}
                label={t('guests.field.kind')}
                error={error('kind')}
            >
                <Select
                    value={member.kind}
                    onValueChange={(kind) => {
                        if (kind === 'adult' || kind === 'child') {
                            onChange({ kind });
                        }
                    }}
                >
                    <SelectTrigger id={id('kind')} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="adult">
                            {t('guests.kind.adult')}
                        </SelectItem>
                        <SelectItem value="child">
                            {t('guests.kind.child')}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </Field>
            <Field
                id={id('email')}
                label={t('guests.field.email')}
                error={error('email')}
            >
                <Input
                    id={id('email')}
                    type="email"
                    value={member.email}
                    maxLength={254}
                    autoComplete="off"
                    aria-invalid={error('email') !== undefined}
                    onChange={(event) =>
                        onChange({ email: event.target.value })
                    }
                />
            </Field>
            <Field
                id={id('phone')}
                label={t('guests.field.phone')}
                error={error('phone')}
            >
                <Input
                    id={id('phone')}
                    type="tel"
                    value={member.phone}
                    maxLength={32}
                    autoComplete="off"
                    aria-invalid={error('phone') !== undefined}
                    onChange={(event) =>
                        onChange({ phone: event.target.value })
                    }
                />
            </Field>
            {canRemove && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onRemove}
                    aria-label={t('guests.member.remove', { n: index + 1 })}
                >
                    <X aria-hidden="true" />
                    {t('guests.member.removeShort')}
                </Button>
            )}
        </fieldset>
    );
}

/** Fiche en lecture seule (sans `guests.edit`) : contact et personnes, aucun champ. */
function HouseholdReadOnly({ household }: { household: Household }) {
    const value = (text: string | null) => text ?? t('guests.panel.none');

    return (
        <div className="space-y-6">
            <p className="text-xs text-muted-foreground">
                {t('guests.panel.readOnly')}
            </p>
            <section className="space-y-1" aria-labelledby="ro-contact">
                <h3 id="ro-contact" className="text-sm font-semibold">
                    {t('guests.panel.contact')}
                </h3>
                <p className="text-sm">{value(household.email)}</p>
                <p className="text-sm">{value(household.phone)}</p>
            </section>
            <section className="space-y-2" aria-labelledby="ro-members">
                <h3 id="ro-members" className="text-sm font-semibold">
                    {t('guests.panel.members')}
                </h3>
                <ul className="space-y-2">
                    {household.members.map((member) => (
                        <li key={member.id} className="text-sm">
                            <span className="font-medium">
                                {[member.firstName, member.lastName]
                                    .filter(Boolean)
                                    .join(' ')}
                            </span>{' '}
                            {member.kind === 'child' && (
                                <Badge variant="outline">
                                    {t('guests.kind.child')}
                                </Badge>
                            )}
                            <span className="block text-xs text-muted-foreground">
                                {[member.email, member.phone]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>
            <HouseholdEventsSection household={household} />
        </div>
    );
}

/** Pied du panneau : enregistrer (ou créer) et, pour un foyer existant, supprimer après confirmation. */
export function HouseholdPanelFooter({ id }: { id: string | null }) {
    const { household, canEdit } = usePage<PanelProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const cancelRef = useRef<HTMLButtonElement>(null);
    const [deleting, setDeleting] = useState(false);

    if (!canEdit || (id !== null && household?.id !== id)) {
        return null;
    }

    return (
        <>
            {household !== null && (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button type="button" variant="outline">
                            <Trash2 aria-hidden="true" />
                            {t('guests.delete.open')}
                        </Button>
                    </DialogTrigger>
                    <DialogContent
                        onOpenAutoFocus={(event) => {
                            event.preventDefault();
                            cancelRef.current?.focus();
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>
                                {t('guests.delete.title')}
                            </DialogTitle>
                            <DialogDescription>
                                {t('guests.delete.text')}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button
                                    ref={cancelRef}
                                    type="button"
                                    variant="outline"
                                >
                                    {t('guests.delete.cancel')}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={deleting}
                                onClick={() =>
                                    router.delete(
                                        destroy.url({
                                            wedding: slug,
                                            household: household.id,
                                        }),
                                        {
                                            onStart: () => setDeleting(true),
                                            onFinish: () => setDeleting(false),
                                        },
                                    )
                                }
                            >
                                <Trash2 aria-hidden="true" />
                                {t('guests.delete.confirm')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
            {household !== null && (
                <CopyInvitationLinkButton householdId={household.id} />
            )}
            <Button type="submit" form={FORM_ID}>
                {household === null ? t('guests.create') : t('guests.save')}
            </Button>
        </>
    );
}
