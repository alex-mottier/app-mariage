import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus, Upload } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { GuestFilters } from '@/guests/guest-filters';
import { HouseholdsTable, PeopleTable } from '@/guests/guest-table';
import { queryParams, type GuestQuery } from '@/guests/filters';
import { summaryText, withoutHouseholdText } from '@/guests/labels';
import { t } from '@/guests/t';
import { guests as guestsRoute } from '@/routes/wedding';
import { importMethod } from '@/routes/wedding/guests';
import { withPanel } from '@/shell/panel';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

type GuestsProps = {
    guests: App.Domains.Guests.Public.Data.GuestListData;
    canEdit: boolean;
};

/**
 * Liste des invités d'un mariage (tâche 24a, lecture seule) : une ligne par personne ou par foyer, filtrée par foyer et
 * par groupe. Les données viennent de `ListGuests` (DTO) ; les filtres vivent dans l'adresse. Le panneau d'un foyer
 * s'ouvre depuis une ligne (`?panel=household:<id>`, tâche 24b) ; « Ajouter un foyer » ouvre `?panel=household`.
 */
export default function WeddingGuests() {
    const { guests, canEdit } = usePage<GuestsProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const query: GuestQuery = {
        view: guests.view,
        household: guests.householdFilter,
        group: guests.groupFilter,
    };
    const rows = guests.view === 'people' ? guests.people : guests.households;
    const withoutHousehold = withoutHouseholdText(guests.withoutHousehold);

    const change = (next: GuestQuery) =>
        router.get(guestsRoute(slug).url, queryParams(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['guests'],
        });

    return (
        <>
            <Head title={t('guests.pageTitle')} />
            <div className="mx-auto max-w-[65rem] p-4 md:p-8">
                <header className="mb-6 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-[-0.02em] md:text-[1.75rem]">
                            {t('guests.title')}
                        </h1>
                        {guests.total > 0 && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                {summaryText(
                                    guests.total,
                                    guests.householdOptions.length,
                                )}{' '}
                                {withoutHousehold}
                            </p>
                        )}
                    </div>
                    {canEdit && (
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href={importMethod(slug).url}
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                <Upload aria-hidden="true" />
                                {t('guests.import')}
                            </Link>
                            <Link
                                href={withPanel(url, {
                                    type: 'household',
                                    id: null,
                                })}
                                preserveScroll
                                preserveState
                                className={buttonVariants()}
                            >
                                <Plus aria-hidden="true" />
                                {t('guests.add')}
                            </Link>
                        </div>
                    )}
                </header>
                {guests.total === 0 ? (
                    <section className="rounded-lg border border-dashed p-8 text-center">
                        <h2 className="text-lg font-semibold">
                            {t('guests.empty.title')}
                        </h2>
                        <p className="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                            {t('guests.empty.text')}
                        </p>
                    </section>
                ) : (
                    <>
                        <GuestFilters
                            query={query}
                            households={guests.householdOptions}
                            groups={guests.groupOptions}
                            onChange={change}
                        />
                        {rows.length === 0 ? (
                            <section
                                className="rounded-lg border border-dashed p-8 text-center"
                                aria-live="polite"
                            >
                                <h2 className="text-lg font-semibold">
                                    {t('guests.emptyFiltered.title')}
                                </h2>
                                <p className="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                                    {t('guests.emptyFiltered.text')}
                                </p>
                            </section>
                        ) : guests.view === 'people' ? (
                            <PeopleTable rows={guests.people} url={url} />
                        ) : (
                            <HouseholdsTable
                                rows={guests.households}
                                url={url}
                            />
                        )}
                    </>
                )}
            </div>
        </>
    );
}
