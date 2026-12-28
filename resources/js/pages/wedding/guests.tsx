import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus, Upload } from 'lucide-react';
import { lazy, Suspense, useMemo, useState } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { GuestFilters } from '@/guests/guest-filters';
import { HouseholdsTable, PeopleTable } from '@/guests/guest-table';
import {
    queryParams,
    responseFilterOf,
    type GuestQuery,
} from '@/guests/filters';
import {
    emptySelection,
    keepVisible,
    personIds,
    toggle,
    toggleAll,
} from '@/guests/selection';
import { summaryText } from '@/guests/labels';
import { t } from '@/guests/t';
import { guests as guestsRoute } from '@/routes/wedding';
import { importMethod } from '@/routes/wedding/guests';
import { withPanel } from '@/shell/panel';
import { currentWeddingSlug } from '@/shell/wedding-switcher';

// Barre et dialogue à la demande : ils ne pèsent sur la page qu'une fois une ligne cochée (budget de poids de l'entrée).
const SelectionBar = lazy(() =>
    import('@/guests/group-actions').then((module) => ({
        default: module.SelectionBar,
    })),
);

// PDF des QR (tâche 29) : à la demande, seulement pour qui a `wedding.export` (budget de poids de l'entrée).
const QrPdfSection = lazy(() =>
    import('@/guests/qr-pdf').then((module) => ({
        default: module.QrPdfSection,
    })),
);

// Foyers proposés (tâche 57c) : à la demande, seulement quand il y a des propositions (budget de poids de l'entrée).
const HouseholdSuggestions = lazy(() =>
    import('@/guests/household-suggestions').then((module) => ({
        default: module.HouseholdSuggestions,
    })),
);

type GuestsProps = {
    householdSuggestions?: App.Domains.Guests.Public.Data.HouseholdSuggestionData[];
    mergeAll?: { merged: number; ignored: number; mixed?: number } | null;
    guests: App.Domains.Guests.Public.Data.GuestListData;
    canEdit: boolean;
    canExport: boolean;
};

/**
 * Liste des invités d'un mariage (tâche 24a, lecture seule) : une ligne par personne ou par foyer, filtrée par foyer et
 * par groupe. En vue Personnes, `guests.edit` ouvre la sélection multiple et « Ajouter au groupe » (tâche 26) : la barre est en tête, collante (26b). Les données viennent de `ListGuests` (DTO) ; les filtres vivent dans l'adresse. Le panneau d'un foyer
 * s'ouvre depuis le foyer d'une ligne (`?panel=household:<id>`, tâche 24b) ; « Ajouter un foyer » ouvre `?panel=household`. La fiche d'une
 * personne s'ouvre d'un clic sur sa ligne (`?panel=person:<id>`) et « + Invité » ouvre `?panel=person` (tâche 24d).
 */
export default function WeddingGuests() {
    const { guests, canEdit, canExport, householdSuggestions, mergeAll } =
        usePage<GuestsProps>().props;
    const { url } = usePage();
    const slug = currentWeddingSlug(url) ?? '';
    const query: GuestQuery = {
        view: guests.view,
        household: guests.householdFilter,
        group: guests.groupFilter,
        response: responseFilterOf(guests.responseFilter),
    };
    const rows = guests.view === 'people' ? guests.people : guests.households;
    const shownIds = useMemo(
        () => guests.people.map((person) => person.id),
        [guests.people],
    );
    // Une ligne que les filtres masquent n'est plus sélectionnée : on n'ajoute jamais à un groupe ce qu'on ne voit pas.
    const [picked, setPicked] = useState(emptySelection);
    // Téléphone : les cases n'apparaissent qu'après « Sélectionner » (sans mode, la liste reste lisible et sans barre vide).
    const [selecting, setSelecting] = useState(false);
    const selected = keepVisible(picked, shownIds);
    const selection =
        canEdit && guests.view === 'people'
            ? {
                  selected,
                  onToggle: (id: string) =>
                      setPicked((current) => toggle(current, id)),
                  onToggleAll: () =>
                      setPicked((current) => toggleAll(current, shownIds)),
              }
            : undefined;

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
                                )}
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
                                    type: 'person',
                                    id: null,
                                })}
                                preserveScroll
                                preserveState
                                aria-label={t('guests.addPerson.label')}
                                className={buttonVariants()}
                            >
                                <Plus aria-hidden="true" />
                                {t('guests.addPerson')}
                            </Link>
                            <Link
                                href={withPanel(url, {
                                    type: 'household',
                                    id: null,
                                })}
                                preserveScroll
                                preserveState
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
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
                        {canEdit &&
                            ((householdSuggestions?.length ?? 0) > 0 ||
                                mergeAll) && (
                                <Suspense fallback={null}>
                                    <HouseholdSuggestions
                                        slug={slug}
                                        suggestions={householdSuggestions ?? []}
                                        result={mergeAll ?? null}
                                    />
                                </Suspense>
                            )}
                        {canExport && (
                            <Suspense fallback={null}>
                                <QrPdfSection />
                            </Suspense>
                        )}
                        {selection && (
                            <Suspense fallback={null}>
                                <SelectionBar
                                    slug={slug}
                                    groups={guests.groupOptions}
                                    personIds={personIds(selected, shownIds)}
                                    onDone={() => {
                                        setPicked(emptySelection);
                                        setSelecting(false);
                                    }}
                                    onClear={() => setPicked(emptySelection)}
                                />
                            </Suspense>
                        )}
                        <GuestFilters
                            query={query}
                            households={guests.householdOptions}
                            groups={guests.groupOptions}
                            onChange={change}
                            selecting={
                                selection && {
                                    active: selecting,
                                    onToggle: () => {
                                        setPicked(emptySelection);
                                        setSelecting(!selecting);
                                    },
                                }
                            }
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
                            <PeopleTable
                                rows={guests.people}
                                url={url}
                                selection={selection}
                                selecting={selecting}
                            />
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
