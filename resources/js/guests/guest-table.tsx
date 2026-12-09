import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { joinNames } from '@/guests/labels';
import { t } from '@/guests/t';

type PersonRow = App.Domains.Guests.Public.Data.GuestPersonRowData;
type HouseholdRow = App.Domains.Guests.Public.Data.GuestHouseholdRowData;

/** Réponse résumée : « en attente » tant que le RSVP n'existe pas (tâche 35) ; jamais un faux « oui ». */
function ResponseBadge({
    response,
}: {
    response: App.Domains.Guests.Public.Data.GuestResponseStatus;
}) {
    return <Badge variant="warning">{t(`guests.response.${response}`)}</Badge>;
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
    title,
    badge,
    details,
    status,
}: {
    title: string;
    badge?: ReactNode;
    details: string[];
    status: ReactNode;
}) {
    return (
        <li className="flex min-h-14 items-center gap-3 py-2">
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2 text-sm font-medium">
                    {title}
                    {badge}
                </p>
                {details.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        {details.join(' · ')}
                    </p>
                )}
            </div>
            {status}
        </li>
    );
}

function PeopleList({ rows }: { rows: readonly PersonRow[] }) {
    return (
        <StackedList label={t('guests.table.caption')}>
            {rows.map((row) => (
                <StackedRow
                    key={row.id}
                    title={row.name}
                    badge={
                        row.kind === 'child' && (
                            <Badge variant="outline">
                                {t('guests.kind.child')}
                            </Badge>
                        )
                    }
                    details={[
                        ...(row.householdName === null
                            ? []
                            : [row.householdName]),
                        ...row.groups,
                    ]}
                    status={<ResponseBadge response={row.response} />}
                />
            ))}
        </StackedList>
    );
}

function HouseholdList({ rows }: { rows: readonly HouseholdRow[] }) {
    return (
        <StackedList label={t('guests.table.captionHouseholds')}>
            {rows.map((row) => (
                <StackedRow
                    key={row.id}
                    title={row.name}
                    details={[joinNames(row.members), ...row.groups]}
                    status={<ResponseBadge response={row.response} />}
                />
            ))}
        </StackedList>
    );
}

/** Vue Personnes sur ordinateur : une ligne par invité (nom, foyer, groupe, réponse). */
export function PeopleTable({ rows }: { rows: readonly PersonRow[] }) {
    return (
        <>
            <PeopleList rows={rows} />
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('guests.table.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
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
                            <TableRow key={row.id} className="h-11">
                                <TableCell className="font-medium">
                                    <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        {row.name}
                                        {row.kind === 'child' && (
                                            <Badge variant="outline">
                                                {t('guests.kind.child')}
                                            </Badge>
                                        )}
                                    </span>
                                    {row.householdName !== null && (
                                        <span className="block text-xs font-normal text-muted-foreground md:hidden">
                                            {row.householdName}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="hidden text-muted-foreground md:table-cell">
                                    {row.householdName ??
                                        t('guests.table.none')}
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
export function HouseholdsTable({ rows }: { rows: readonly HouseholdRow[] }) {
    return (
        <>
            <HouseholdList rows={rows} />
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
                                    {row.name}
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {joinNames(row.members)}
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
