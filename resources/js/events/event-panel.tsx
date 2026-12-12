import { Link, router, usePage } from '@inertiajs/react';
import { MapPin, Trash2, Users } from 'lucide-react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import InputError from '@/components/input-error';
import { show as showResponses } from '@/actions/App/Http/Controllers/EventResponsesController';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Spinner } from '@/components/ui/spinner';
import { useCan } from '@/hooks/use-can';
import {
    blankEvent,
    fieldsOf,
    payloadOf,
    type EventFields,
} from '@/events/event-form';
import { t } from '@/events/t';
import { destroy, store, update } from '@/routes/wedding/events';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type EventData = App.Domains.Core.Public.Data.EventData;
type PanelProps = { event: EventData | null };

export const FORM_ID = 'event-form';

/**
 * Fiche d'un événement en panneau (`?panel=event:<id>`, ou `?panel=event` pour un événement neuf, tâche 27a). Les données
 * viennent de la prop `event` (DTO chargé seulement quand le panneau est demandé). L'écran entier exige `events.manage` :
 * le panneau est toujours un formulaire. Le lieu s'ouvre par un lien OpenStreetMap, jamais une carte intégrée.
 */
export function EventPanel({ id }: { id: string | null }) {
    const { event } = usePage<PanelProps>().props;

    if (id !== null && event?.id !== id) {
        return (
            <p
                className="flex items-center gap-2 text-sm text-muted-foreground"
                role="status"
            >
                <Spinner />
                {t('events.panel.loading')}
            </p>
        );
    }

    return <EventForm key={id ?? 'new'} event={event} />;
}

function EventForm({ event }: { event: EventData | null }) {
    const { url } = usePage();
    const can = useCan();
    const slug = currentWeddingSlug(url) ?? '';
    const [fields, setFields] = useState<EventFields>(
        event === null ? blankEvent() : fieldsOf(event),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const set = (change: Partial<EventFields>) =>
        setFields((current) => ({ ...current, ...change }));

    const submit = (submitted: FormEvent) => {
        submitted.preventDefault();

        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (received: Record<string, string>) => setErrors(received),
            onSuccess: () => setErrors({}),
        };
        const body = payloadOf(fields);

        if (event === null) {
            router.post(store.url(slug), body, options);
        } else {
            router.put(
                update.url({ wedding: slug, event: event.id }),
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
                    {t('events.panel.details')}
                </legend>
                <Field
                    id="event-name"
                    label={t('events.field.name')}
                    error={errors.name}
                >
                    <Input
                        id="event-name"
                        value={fields.name}
                        required
                        maxLength={120}
                        autoComplete="off"
                        aria-invalid={errors.name !== undefined}
                        onChange={(e) => set({ name: e.target.value })}
                    />
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field
                        id="event-starts"
                        label={t('events.field.startsAt')}
                        error={errors.starts_at}
                    >
                        <Input
                            id="event-starts"
                            type="datetime-local"
                            value={fields.starts_at}
                            aria-invalid={errors.starts_at !== undefined}
                            onChange={(e) => set({ starts_at: e.target.value })}
                        />
                    </Field>
                    <Field
                        id="event-ends"
                        label={t('events.field.endsAt')}
                        error={errors.ends_at}
                    >
                        <Input
                            id="event-ends"
                            type="datetime-local"
                            value={fields.ends_at}
                            aria-invalid={errors.ends_at !== undefined}
                            onChange={(e) => set({ ends_at: e.target.value })}
                        />
                    </Field>
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('events.field.timeHint')}
                </p>
            </fieldset>

            <fieldset className="space-y-3">
                <legend className="mb-1 text-sm font-semibold">
                    {t('events.panel.place')}
                </legend>
                <Field
                    id="event-venue"
                    label={t('events.field.venue')}
                    error={errors.venue}
                    hint={t('events.field.venueHint')}
                >
                    <Input
                        id="event-venue"
                        value={fields.venue}
                        maxLength={120}
                        autoComplete="off"
                        aria-invalid={errors.venue !== undefined}
                        onChange={(e) => set({ venue: e.target.value })}
                    />
                </Field>
                <Field
                    id="event-address"
                    label={t('events.field.address')}
                    error={errors.address}
                >
                    <Input
                        id="event-address"
                        value={fields.address}
                        maxLength={255}
                        autoComplete="off"
                        aria-invalid={errors.address !== undefined}
                        onChange={(e) => set({ address: e.target.value })}
                    />
                </Field>
                {event?.mapUrl != null && (
                    <p className="text-sm">
                        {/* Lien simple (S4, conformité) : OpenStreetMap s'ouvre dans un autre onglet, sans carte intégrée. */}
                        <a
                            href={event.mapUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1.5 font-medium underline underline-offset-4"
                        >
                            <MapPin className="size-4" aria-hidden="true" />
                            {t('events.map.link')}
                        </a>
                        <span className="mt-1 block text-xs text-muted-foreground">
                            {t('events.map.hint')}
                        </span>
                    </p>
                )}
            </fieldset>

            <fieldset className="space-y-2">
                <legend className="mb-1 text-sm font-semibold">
                    {t('events.panel.replies')}
                </legend>
                <div className="flex items-start gap-3">
                    <Checkbox
                        id="event-rsvp"
                        checked={fields.rsvp_enabled}
                        aria-describedby="event-rsvp-hint"
                        className="mt-0.5 size-5"
                        onCheckedChange={(checked) =>
                            set({ rsvp_enabled: checked === true })
                        }
                    />
                    <div className="space-y-1">
                        <Label htmlFor="event-rsvp">
                            {t('events.field.rsvp')}
                        </Label>
                        <p
                            id="event-rsvp-hint"
                            className="text-xs text-muted-foreground"
                        >
                            {t('events.field.rsvpHint')}
                        </p>
                    </div>
                </div>
                {event !== null && can('rsvp.manage') && (
                    <Link
                        href={showResponses.url({
                            wedding: slug,
                            event: event.id,
                        })}
                        className={buttonVariants({
                            variant: 'outline',
                            size: 'sm',
                        })}
                    >
                        <Users aria-hidden="true" />
                        {t('events.panel.seeResponses')}
                    </Link>
                )}
            </fieldset>
        </form>
    );
}

function Field({
    id,
    label,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint !== undefined && (
                <p className="text-xs text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} id={`${id}-error`} role="alert" />
        </div>
    );
}

/** Pied du panneau : enregistrer (ou créer) et, pour un événement existant, supprimer après confirmation. */
export function EventPanelFooter({ id }: { id: string | null }) {
    const { event } = usePage<PanelProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const cancelRef = useRef<HTMLButtonElement>(null);
    const [deleting, setDeleting] = useState(false);

    if (id !== null && event?.id !== id) {
        return null;
    }

    return (
        <>
            {event !== null && (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button type="button" variant="outline">
                            <Trash2 aria-hidden="true" />
                            {t('events.delete.open')}
                        </Button>
                    </DialogTrigger>
                    <DialogContent
                        onOpenAutoFocus={(e) => {
                            e.preventDefault();
                            cancelRef.current?.focus();
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>
                                {t('events.delete.title')}
                            </DialogTitle>
                            <DialogDescription>
                                {t('events.delete.text')}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button
                                    ref={cancelRef}
                                    type="button"
                                    variant="outline"
                                >
                                    {t('events.delete.cancel')}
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
                                            event: event.id,
                                        }),
                                        {
                                            onStart: () => setDeleting(true),
                                            onFinish: () => setDeleting(false),
                                        },
                                    )
                                }
                            >
                                <Trash2 aria-hidden="true" />
                                {t('events.delete.confirm')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
            <Button type="submit" form={FORM_ID}>
                {event === null ? t('events.create') : t('events.save')}
            </Button>
        </>
    );
}
