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
 * Vue Personnes : une ligne par invité (nom, foyer, groupe, réponse). Sous `md` le foyer passe sous le nom et le groupe
 * disparaît (tableau de plus de 3 colonnes = liste, design.md §6 ; la vue mobile complète est la tâche 24c).
 */
export function PeopleTable({ rows }: { rows: readonly PersonRow[] }) {
    return (
        <Table>
            <caption className="sr-only">{t('guests.table.caption')}</caption>
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead scope="col">{t('guests.table.name')}</TableHead>
                    <TableHead scope="col" className="hidden md:table-cell">
                        {t('guests.table.household')}
                    </TableHead>
                    <TableHead scope="col" className="hidden md:table-cell">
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
                            {row.householdName ?? t('guests.table.none')}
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
    );
}

/** Vue Foyers : une ligne par foyer (nom, personnes, groupe, réponse). */
export function HouseholdsTable({ rows }: { rows: readonly HouseholdRow[] }) {
    return (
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
                    <TableHead scope="col" className="hidden md:table-cell">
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
    );
}
