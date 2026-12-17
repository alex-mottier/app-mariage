import { Link, router } from '@inertiajs/react';
import { Fragment, type MouseEvent, type ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { PlusOneBadge } from '@/guests/plus-one';
import { joinNames } from '@/guests/labels';
import { allSelected, type Selection } from '@/guests/selection';
import { t } from '@/guests/t';
import { withPanel } from '@/shell/panel';

type PersonRow = App.Domains.Guests.Public.Data.GuestPersonRowData;
type HouseholdRow = App.Domains.Guests.Public.Data.GuestHouseholdRowData;

/** Sélection multiple de la vue Personnes (tâche 26) : absente sans le droit `guests.edit`, la colonne n'existe alors pas. */
export type RowSelection = {
    selected: Selection;
    onToggle: (id: string) => void;
    onToggleAll: () => void;
};

function RowCheckbox({
    name,
    id,
    selection,
}: {
    name: string;
    id: string;
    selection: RowSelection;
}) {
    return (
        <Checkbox
            checked={selection.selected.has(id)}
            onCheckedChange={() => selection.onToggle(id)}
            aria-label={t('guests.select.row', { name })}
            className="size-5"
        />
    );
}

/** Lien d'une ligne vers la fiche de son foyer : l'adresse garde le panneau ouvert (`?panel=household:<id>`). */
function HouseholdLink({
    url,
    householdId,
    name,
    children,
}: {
    url: string;
    householdId: string;
    name: string;
    children: React.ReactNode;
}) {
    return (
        <Link
            href={withPanel(url, { type: 'household', id: householdId })}
            preserveScroll
            preserveState
            aria-label={t('guests.row.open', { name })}
            className="rounded-sm outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
        >
            {children}
        </Link>
    );
}

/** Lien du nom d'une personne vers sa fiche (`?panel=person:<id>`, tâche 24d) : le clic sur le reste de la ligne y mène aussi. */
function PersonLink({
    url,
    personId,
    name,
}: {
    url: string;
    personId: string;
    name: string;
}) {
    return (
        <Link
            href={withPanel(url, { type: 'person', id: personId })}
            preserveScroll
            preserveState
            aria-label={t('guests.row.openPerson', { name })}
            className="rounded-sm outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
        >
            {name}
        </Link>
    );
}

/**
 * Un clic sur une ligne de la vue Personnes ouvre la fiche de la personne. Les liens, boutons et cases de la ligne gardent leur
 * propre action (le foyer ouvre sa fiche, la case coche) ; le clavier passe par le lien du nom.
 */
function rowOpener(url: string, personId: string) {
    return (event: MouseEvent<HTMLElement>) => {
        const target = event.target;

        if (
            target instanceof Element &&
            target.closest('a, button, input, label, [role="checkbox"]')
        ) {
            return;
        }

        router.visit(withPanel(url, { type: 'person', id: personId }), {
            preserveScroll: true,
            preserveState: true,
        });
    };
}

/**
 * Réponse résumée (tâche 35b) : « répondu », « en attente » ou « sans événement » pour une personne ; pour un foyer, « 2/3 » (les
 * personnes invitées qui ont répondu), avec le statut dit aussi à voix haute et par la couleur.
 */
function ResponseBadge({
    response,
    summary,
}: {
    response: App.Domains.Guests.Public.Data.GuestResponseStatus;
    summary?: { answered: number; total: number };
}) {
    const status = t(`guests.response.${response}`);
    const variant =
        response === 'answered'
            ? 'success'
            : response === 'pending'
              ? 'warning'
              : 'outline';

    if (summary === undefined || response === 'none') {
        return <Badge variant={variant}>{status}</Badge>;
    }

    return (
        <Badge
            variant={variant}
            aria-label={t('guests.response.summaryLabel', {
                answered: String(summary.answered),
                total: String(summary.total),
                status,
            })}
        >
            {t('guests.response.summary', {
                answered: String(summary.answered),
                total: String(summary.total),
            })}
        </Badge>
    );
}

/**
 * Sous `md` (mobile) : liste de lignes empilées, une par entrée, hauteur d'au moins 56 px (cibles ≥ 44 px) ; le nom au
 * premier plan, foyer et groupe en dessous, la réponse à droite (design.md §6 : un tableau de plus de 3 colonnes devient
 * une liste). Le tableau est réservé à `md` et plus, pour ne pas dupliquer le contenu aux lecteurs d'écran.
 */
function StackedList({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <ul
            aria-label={label}
            className="divide-y divide-border border-y border-border md:hidden"
            data-test="guest-list"
        >
            {children}
        </ul>
    );
}

function StackedRow({
    leading,
    title,
    badge,
    details,
    status,
    onOpen,
}: {
    leading?: ReactNode;
    title: ReactNode;
    badge?: ReactNode;
    details: ReactNode[];
    status: ReactNode;
    onOpen?: (event: MouseEvent<HTMLElement>) => void;
}) {
    return (
        <li
            className={`flex min-h-14 items-center gap-3 py-2${onOpen ? ' cursor-pointer' : ''}`}
            onClick={onOpen}
        >
            {leading}
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2 text-sm font-medium">
                    {title}
                    {badge}
                </p>
                {details.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {details.map((detail, index) => (
                            <Fragment key={index}>
                                {index > 0 && ' · '}
                                {detail}
                            </Fragment>
                        ))}
                    </p>
                )}
            </div>
            {status}
        </li>
    );
}

function PeopleList({
    rows,
    url,
    selection,
}: {
    rows: readonly PersonRow[];
    url: string;
    selection?: RowSelection;
}) {
    return (
        <StackedList label={t('guests.table.caption')}>
            {rows.map((row) => (
                <StackedRow
                    key={row.id}
                    leading={
                        selection && (
                            <RowCheckbox
                                id={row.id}
                                name={row.name}
                                selection={selection}
                            />
                        )
                    }
                    onOpen={rowOpener(url, row.id)}
                    title={
                        <PersonLink
                            url={url}
                            personId={row.id}
                            name={row.name}
                        />
                    }
                    badge={
                        <>
                            {row.kind === 'child' && (
                                <Badge variant="outline">
                                    {t('guests.kind.child')}
                                </Badge>
                            )}
                            <PlusOneBadge info={row} />
                        </>
                    }
                    details={[
                        <HouseholdLink
                            key="household"
                            url={url}
                            householdId={row.householdId}
                            name={row.householdName}
                        >
                            {row.householdName}
                        </HouseholdLink>,
                        ...row.groups,
                    ]}
                    status={<ResponseBadge response={row.response} />}
                />
            ))}
        </StackedList>
    );
}

function HouseholdList({
    rows,
    url,
}: {
    rows: readonly HouseholdRow[];
    url: string;
}) {
    return (
        <StackedList label={t('guests.table.captionHouseholds')}>
            {rows.map((row) => (
                <StackedRow
                    key={row.id}
                    title={
                        <HouseholdLink
                            url={url}
                            householdId={row.id}
                            name={row.name}
                        >
                            {row.name}
                        </HouseholdLink>
                    }
                    details={[joinNames(row.members), ...row.groups]}
                    status={
                        <ResponseBadge response={row.response} summary={row} />
                    }
                />
            ))}
        </StackedList>
    );
}

/** Vue Personnes sur ordinateur : une ligne par invité (nom, foyer, groupe, réponse). */
export function PeopleTable({
    rows,
    url,
    selection,
    selecting = false,
}: {
    rows: readonly PersonRow[];
    url: string;
    selection?: RowSelection;
    /** Téléphone : les cases n'apparaissent que dans ce mode (bouton « Sélectionner »). Le tableau les montre toujours. */
    selecting?: boolean;
}) {
    return (
        <>
            <PeopleList
                rows={rows}
                url={url}
                selection={selecting ? selection : undefined}
            />
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('guests.table.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            {selection && (
                                <TableHead scope="col" className="w-10">
                                    <Checkbox
                                        checked={allSelected(
                                            selection.selected,
                                            rows.map((row) => row.id),
                                        )}
                                        onCheckedChange={selection.onToggleAll}
                                        aria-label={t('guests.select.all')}
                                    />
                                </TableHead>
                            )}
                            <TableHead scope="col">
                                {t('guests.table.name')}
                            </TableHead>
                            <TableHead
                                scope="col"
                                className="hidden md:table-cell"
                            >
                                {t('guests.table.household')}
                            </TableHead>
                            <TableHead
                                scope="col"
                                className="hidden md:table-cell"
                            >
                                {t('guests.table.group')}
                            </TableHead>
                            <TableHead scope="col">
                                {t('guests.table.response')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow
                                key={row.id}
                                className="h-11 cursor-pointer"
                                onClick={rowOpener(url, row.id)}
                            >
                                {selection && (
                                    <TableCell>
                                        <RowCheckbox
                                            id={row.id}
                                            name={row.name}
                                            selection={selection}
                                        />
                                    </TableCell>
                                )}
                                <TableCell className="font-medium">
                                    <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        <PersonLink
                                            url={url}
                                            personId={row.id}
                                            name={row.name}
                                        />
                                        {row.kind === 'child' && (
                                            <Badge variant="outline">
                                                {t('guests.kind.child')}
                                            </Badge>
                                        )}
                                        <PlusOneBadge info={row} />
                                    </span>
                                    <span className="block text-xs font-normal text-muted-foreground md:hidden">
                                        {row.householdName}
                                    </span>
                                </TableCell>
                                <TableCell className="hidden text-muted-foreground md:table-cell">
                                    <HouseholdLink
                                        url={url}
                                        householdId={row.householdId}
                                        name={row.householdName}
                                    >
                                        {row.householdName}
                                    </HouseholdLink>
                                </TableCell>
                                <TableCell className="hidden text-muted-foreground md:table-cell">
                                    {joinNames(row.groups)}
                                </TableCell>
                                <TableCell>
                                    <ResponseBadge response={row.response} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </>
    );
}

/** Vue Foyers : une ligne par foyer (nom, personnes, groupe, réponse). */
export function HouseholdsTable({
    rows,
    url,
}: {
    rows: readonly HouseholdRow[];
    url: string;
}) {
    return (
        <>
            <HouseholdList rows={rows} url={url} />
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('guests.table.captionHouseholds')}
                    </caption>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            <TableHead scope="col">
                                {t('guests.table.household')}
                            </TableHead>
                            <TableHead scope="col">
                                {t('guests.table.people')}
                            </TableHead>
                            <TableHead
                                scope="col"
                                className="hidden md:table-cell"
                            >
                                {t('guests.table.group')}
                            </TableHead>
                            <TableHead scope="col">
                                {t('guests.table.response')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id} className="h-11">
                                <TableCell className="font-medium">
                                    <HouseholdLink
                                        url={url}
                                        householdId={row.id}
                                        name={row.name}
                                    >
                                        {row.name}
                                    </HouseholdLink>
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {joinNames(row.members)}
                                </TableCell>
                                <TableCell className="hidden text-muted-foreground md:table-cell">
                                    {joinNames(row.groups)}
                                </TableCell>
                                <TableCell>
                                    <ResponseBadge
                                        response={row.response}
                                        summary={row}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </>
    );
}
