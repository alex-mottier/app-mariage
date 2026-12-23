import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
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
import { Field, PersonIdentityFields } from '@/guests/person-fields';
import { NewPersonGroups } from '@/guests/new-person-groups';
import { PlusOneBadge, PlusOneField } from '@/guests/plus-one';
import { PersonGroups } from '@/guests/person-groups';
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
    const refusalRef = useRef<HTMLDivElement>(null);
    const refusal = errors.household ?? errors.members;

    // Un refus global (foyer changé, personne liée à un compte, plafond) peut tomber hors de la zone visible du panneau.
    useEffect(() => {
        if (refusal !== undefined) {
            refusalRef.current?.focus();
        }
    }, [refusal]);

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
            {refusal !== undefined && (
                <div
                    ref={refusalRef}
                    role="alert"
                    tabIndex={-1}
                    className="space-y-2 rounded-lg border border-destructive/40 bg-destructive/14 p-3 outline-none"
                >
                    <InputError message={refusal} />
                    {errors.household !== undefined && household !== null && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                setFields(fieldsOf(household));
                                setErrors({});
                            }}
                        >
                            {t('guests.panel.reload')}
                        </Button>
                    )}
                </div>
            )}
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
                <Field
                    id="household-address"
                    label={t('guests.field.address')}
                    error={errors.address}
                >
                    <Input
                        id="household-address"
                        value={fields.address}
                        maxLength={300}
                        autoComplete="off"
                        aria-invalid={errors.address !== undefined}
                        onChange={(event) =>
                            setFields({
                                ...fields,
                                address: event.target.value,
                            })
                        }
                    />
                </Field>
            </fieldset>

            <section className="space-y-3" aria-labelledby="household-members">
                <h3 id="household-members" className="text-sm font-semibold">
                    {t('guests.panel.members')}
                </h3>
                {fields.members.map((member, index) => (
                    <MemberFieldset
                        key={member.id ?? `new-${index}`}
                        index={index}
                        member={member}
                        errors={errors}
                        saved={household?.members.find(
                            (saved) => saved.id === member.id,
                        )}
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
        </form>
    );
}

type MemberProps = {
    index: number;
    member: MemberFields;
    errors: Record<string, string>;
    /** La personne telle qu'enregistrée : absente pour une personne à créer (ses groupes se choisissent dans le formulaire, 24f). */
    saved?: Household['members'][number];
    canRemove: boolean;
    onChange: (change: Partial<MemberFields>) => void;
    onRemove: () => void;
};

function MemberFieldset({
    index,
    member,
    errors,
    saved,
    canRemove,
    onChange,
    onRemove,
}: MemberProps) {
    const error = (field: string) => errors[`members.${index}.${field}`];
    const label = t('guests.member.label', { n: index + 1 });

    return (
        <fieldset className="space-y-3 rounded-lg border border-border p-3">
            <legend className="px-1 text-xs font-medium text-muted-foreground">
                {label}
            </legend>
            <PersonIdentityFields
                prefix={`member-${index}`}
                member={member}
                error={error}
                onChange={onChange}
            />
            {saved ? (
                <PersonGroups member={saved} />
            ) : (
                <NewPersonGroups
                    idPrefix={`member-${index}`}
                    value={member}
                    error={error('group_ids') ?? error('new_groups')}
                    onChange={onChange}
                />
            )}
            <PlusOneField
                id={`member-${index}-plus-one`}
                member={member}
                saved={saved}
                error={error('plus_one_allowed')}
                onChange={onChange}
            />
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
                <p className="text-sm">{value(household.address)}</p>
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
                            <PlusOneBadge info={member} />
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
    const [deleteError, setDeleteError] = useState<string | undefined>();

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
                        <InputError message={deleteError} role="alert" />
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
                                            onStart: () => {
                                                setDeleting(true);
                                                setDeleteError(undefined);
                                            },
                                            onFinish: () => setDeleting(false),
                                            onError: (received) =>
                                                setDeleteError(
                                                    received.household ??
                                                        t(
                                                            'guests.delete.failed',
                                                        ),
                                                ),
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
