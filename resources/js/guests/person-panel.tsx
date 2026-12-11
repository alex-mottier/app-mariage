import { Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { buttonVariants, Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { PersonEventsSection } from '@/guests/household-events';
import type { MemberFields } from '@/guests/household-form';
import { Field, PersonIdentityFields } from '@/guests/person-fields';
import {
    blankPerson,
    personFieldsOf,
    personPayloadOf,
} from '@/guests/person-form';
import { NewPersonGroups } from '@/guests/new-person-groups';
import { PlusOneBadge, PlusOneField } from '@/guests/plus-one';
import { PersonGroups } from '@/guests/person-groups';
import { t } from '@/guests/t';
import { guests as guestsRoute } from '@/routes/wedding';
import { withPanel } from '@/shell/panel';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type Person = App.Domains.Guests.Public.Data.PersonData;
type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;
type PanelProps = {
    person: Person | null;
    canEdit: boolean;
    guests?: { householdOptions: readonly Option[] };
};

export const FORM_ID = 'person-form';

/**
 * Adresse des écritures d'une personne (`POST guests/people`, `PUT guests/people/{id}`). Les deux routes n'ont pas de nom
 * Wayfinder à dessein : une route nommée entre dans l'objet `wedding` de l'entrée du back-office (budget de poids) ; on part
 * donc de la route de la liste. Un test PHP épingle ces adresses.
 */
const peopleUrl = (slug: string, id?: string) =>
    `${guestsRoute(slug).url}/people${id === undefined ? '' : `/${id}`}`;

const fullName = (person: Person) =>
    [person.firstName, person.lastName].filter(Boolean).join(' ');

/**
 * Fiche d'une personne en panneau (`?panel=person:<id>`, ou `?panel=person` pour un invité à ajouter, tâche 24d). Les données
 * viennent de la prop `person` (DTO chargé par `ShowPerson` seulement quand le panneau est demandé). Même mise en page que la
 * fiche du foyer (champs, groupes, événements). Sans le droit `guests.edit` (`canEdit`) la fiche est en lecture seule ; le
 * serveur refuse de toute façon l'écriture (403).
 */
export function PersonPanel({ id }: { id: string | null }) {
    const { person, canEdit } = usePage<PanelProps>().props;

    if (id === null && !canEdit) {
        return (
            <p className="text-sm text-muted-foreground">
                {t('guests.panel.readOnly')}
            </p>
        );
    }

    if (id !== null && person?.id !== id) {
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

    if (!canEdit) {
        return person && <PersonReadOnly person={person} />;
    }

    return (
        <div className="space-y-6">
            <PersonForm key={id ?? 'new'} person={person} />
            {person !== null && <PersonEventsSection person={person} />}
        </div>
    );
}

function PersonForm({ person }: { person: Person | null }) {
    const { url, props } = usePage<PanelProps>();
    const slug = currentWeddingSlug(url) ?? '';
    const households = props.guests?.householdOptions ?? [];
    const [fields, setFields] = useState<MemberFields>(
        person === null ? blankPerson() : personFieldsOf(person),
    );
    // Création seulement : par défaut un foyer neuf, créé avec la personne ; sinon le foyer existant choisi.
    const [attach, setAttach] = useState(false);
    const [householdId, setHouseholdId] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (received: Record<string, string>) => setErrors(received),
            onSuccess: () => setErrors({}),
        };

        if (person === null) {
            router.post(
                peopleUrl(slug),
                personPayloadOf(
                    fields,
                    attach && householdId !== '' ? householdId : null,
                ) as Record<string, never>,
                options,
            );
        } else {
            router.put(
                peopleUrl(slug, person.id),
                personPayloadOf(fields, null) as Record<string, never>,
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
            <fieldset className="space-y-3 rounded-lg border border-border p-3">
                <legend className="px-1 text-xs font-medium text-muted-foreground">
                    {t('guests.person.legend')}
                </legend>
                <PersonIdentityFields
                    prefix="person"
                    member={fields}
                    error={(field) => errors[field]}
                    onChange={(change) =>
                        setFields((current) => ({ ...current, ...change }))
                    }
                />
                {person === null ? (
                    <NewPersonGroups
                        idPrefix="person"
                        value={fields}
                        error={errors.group_ids ?? errors.new_groups}
                        onChange={(selection) =>
                            setFields((current) => ({
                                ...current,
                                ...selection,
                            }))
                        }
                    />
                ) : (
                    <PersonGroups member={person} />
                )}
                <PlusOneField
                    id="person-plus-one"
                    member={fields}
                    saved={person ?? undefined}
                    error={errors.plus_one_allowed}
                    onChange={(change) =>
                        setFields((current) => ({ ...current, ...change }))
                    }
                />
                {person?.plusOneOfName != null && (
                    <p className="text-sm">
                        <PlusOneBadge info={person} />
                    </p>
                )}
            </fieldset>

            <section className="space-y-3" aria-labelledby="person-household">
                <h3 id="person-household" className="text-sm font-semibold">
                    {t('guests.person.household')}
                </h3>
                {person === null ? (
                    <HouseholdChoice
                        households={households}
                        attach={attach}
                        householdId={householdId}
                        error={errors.household_id}
                        onAttach={setAttach}
                        onChoose={setHouseholdId}
                    />
                ) : (
                    <HouseholdLink person={person} />
                )}
            </section>
        </form>
    );
}

/** Foyer d'un invité à ajouter : un foyer neuf, à son nom (par défaut), ou un foyer existant du mariage. */
function HouseholdChoice({
    households,
    attach,
    householdId,
    error,
    onAttach,
    onChoose,
}: {
    households: readonly Option[];
    attach: boolean;
    householdId: string;
    error?: string;
    onAttach: (attach: boolean) => void;
    onChoose: (id: string) => void;
}) {
    return (
        <div className="space-y-3">
            {!attach && (
                <p className="text-xs text-muted-foreground">
                    {t('guests.person.householdNew')}
                </p>
            )}
            {households.length > 0 && (
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="person-attach"
                        checked={attach}
                        onCheckedChange={(checked) =>
                            onAttach(checked === true)
                        }
                        className="size-5"
                    />
                    <Label htmlFor="person-attach">
                        {t('guests.person.attach')}
                    </Label>
                </div>
            )}
            {attach && (
                <Field
                    id="person-household-id"
                    label={t('guests.person.chooseHousehold')}
                    error={error}
                >
                    <Select value={householdId} onValueChange={onChoose}>
                        <SelectTrigger
                            id="person-household-id"
                            className="w-full"
                        >
                            <SelectValue
                                placeholder={t(
                                    'guests.person.choosePlaceholder',
                                )}
                            />
                        </SelectTrigger>
                        <SelectContent>
                            {households.map((household) => (
                                <SelectItem
                                    key={household.id}
                                    value={household.id}
                                >
                                    {household.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Field>
            )}
            {!attach && <InputError message={error} role="alert" />}
        </div>
    );
}

/** Foyer d'un invité existant : son nom et le lien vers sa fiche (le foyer porte le lien d'invitation et les réponses). */
function HouseholdLink({ person }: { person: Person }) {
    const { url } = usePage();

    return (
        <div className="flex flex-wrap items-center justify-between gap-2">
            <p className="text-sm font-medium">{person.householdName}</p>
            <Link
                href={withPanel(url, {
                    type: 'household',
                    id: person.householdId,
                })}
                preserveScroll
                preserveState
                aria-label={t('guests.person.viewHouseholdLabel', {
                    name: person.householdName,
                })}
                className={buttonVariants({ variant: 'outline', size: 'sm' })}
            >
                {t('guests.person.viewHousehold')}
            </Link>
        </div>
    );
}

/** Fiche en lecture seule (sans `guests.edit`) : nom, contact et groupes, aucun champ. */
function PersonReadOnly({ person }: { person: Person }) {
    const value = (text: string | null) => text ?? t('guests.panel.none');

    return (
        <div className="space-y-6">
            <p className="text-xs text-muted-foreground">
                {t('guests.panel.readOnly')}
            </p>
            <section className="space-y-1" aria-labelledby="ro-person">
                <h3 id="ro-person" className="text-sm font-semibold">
                    {fullName(person)}{' '}
                    {person.kind === 'child' && (
                        <Badge variant="outline">
                            {t('guests.kind.child')}
                        </Badge>
                    )}
                </h3>
                <p className="text-sm">{value(person.email)}</p>
                <p className="text-sm">{value(person.phone)}</p>
            </section>
            {(person.plusOneAllowed || person.plusOneOfName !== null) && (
                <p className="text-sm">
                    <PlusOneBadge info={person} />
                </p>
            )}
            <section className="space-y-2" aria-labelledby="ro-person-groups">
                <h3 id="ro-person-groups" className="text-sm font-semibold">
                    {t('guests.groups.title')}
                </h3>
                {person.groups.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('guests.panel.noGroups')}
                    </p>
                ) : (
                    <ul className="flex flex-wrap gap-1.5">
                        {person.groups.map((group) => (
                            <li
                                key={group.id}
                                className="rounded-full border border-border px-3 py-1 text-xs font-medium"
                            >
                                {group.name}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            <section className="space-y-1" aria-labelledby="ro-person-house">
                <h3 id="ro-person-house" className="text-sm font-semibold">
                    {t('guests.person.household')}
                </h3>
                <HouseholdLink person={person} />
            </section>
            <PersonEventsSection person={person} />
        </div>
    );
}

/** Pied du panneau : ajouter l'invité (nouvelle fiche) ou enregistrer (fiche existante). */
export function PersonPanelFooter({ id }: { id: string | null }) {
    const { person, canEdit } = usePage<PanelProps>().props;

    if (!canEdit || (id !== null && person?.id !== id)) {
        return null;
    }

    return (
        <Button type="submit" form={FORM_ID}>
            {person === null ? t('guests.person.add') : t('guests.save')}
        </Button>
    );
}
