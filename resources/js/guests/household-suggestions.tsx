import { router } from '@inertiajs/react';
import { Check, ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    accept,
    acceptAll,
    move,
} from '@/actions/App/Http/Controllers/HouseholdSuggestionController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { t } from '@/guests/t';

type Suggestion = App.Domains.Guests.Public.Data.HouseholdSuggestionData;

type Props = {
    slug: string;
    suggestions: readonly Suggestion[];
    /** Résultat du dernier « Tout accepter » (flash `merge_all`), affiché même quand il ne reste aucune proposition. */
    result?: { merged: number; ignored: number; mixed?: number } | null;
};

/**
 * Foyers proposés (tâche 57c) : des foyers qui partagent la même adresse. Une proposition à la fois (précédent / suivant),
 * pour que le panneau garde une hauteur bornée et que le titre et la pagination de la liste restent à l'écran (55c3) :
 * « Tout accepter » en tête, « Accepter » pour la proposition affichée, et pour chaque personne un choix « Déplacer vers »
 * limité aux autres foyers de la proposition. Le serveur refait toutes les vérifications ; une proposition qui ne tient pas
 * dans un foyer (`fits` faux) n'a pas de bouton « Accepter ».
 */
export function HouseholdSuggestions({
    slug,
    suggestions,
    result = null,
}: Props) {
    const [index, setIndex] = useState(0);
    const [busy, setBusy] = useState(false);

    const [errors, setErrors] = useState<Record<string, string>>({});
    const outcome =
        result === null ? null : (
            <p
                role="status"
                className="mb-4 rounded-lg border bg-card p-3 text-sm"
            >
                {result.ignored > 0
                    ? t('guests.suggest.resultIgnored', {
                          merged: result.merged,
                          ignored: result.ignored,
                      })
                    : t('guests.suggest.result', { merged: result.merged })}
                {(result.mixed ?? 0) > 0 &&
                    ` ${t('guests.suggest.resultMixed', { mixed: result.mixed ?? 0 })}`}
            </p>
        );

    if (suggestions.length === 0) {
        return outcome;
    }

    // « Tout accepter » ne prend que les groupes qui tiennent dans un foyer et dont les noms sont les mêmes (57b, S1).
    const bulk = suggestions.filter(
        (suggestion) => suggestion.fits && !suggestion.mixedFamilyNames,
    );
    const at = Math.min(index, suggestions.length - 1);
    const current = suggestions[at];
    const options = {
        preserveScroll: true,
        onFinish: () => setBusy(false),
        onError: (received: Record<string, string>) => setErrors(received),
        onSuccess: () => setErrors({}),
    };
    const post = (url: string, data: Record<string, string | string[]>) => {
        setBusy(true);
        router.post(url, data, options);
    };

    return (
        <>
            {outcome}
            <section
                aria-labelledby="household-suggestions-title"
                className="mb-4 rounded-lg border bg-card p-4"
            >
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2
                            id="household-suggestions-title"
                            className="text-base font-semibold"
                        >
                            {t('guests.suggest.title', {
                                count: suggestions.length,
                            })}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('guests.suggest.hint')}
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy || bulk.length === 0}
                        onClick={() => {
                            setBusy(true);
                            router.post(
                                acceptAll(slug).url,
                                {
                                    groups: bulk.map((suggestion) =>
                                        suggestion.households.map(
                                            (household) => household.id,
                                        ),
                                    ),
                                },
                                options,
                            );
                        }}
                    >
                        <Check aria-hidden="true" />
                        {t('guests.suggest.acceptAll', { count: bulk.length })}
                    </Button>
                </div>
                <InputError
                    message={errors.household_ids ?? errors.household_id}
                    role="alert"
                />
                <div className="mt-3 rounded-md border p-3">
                    <p className="text-sm font-medium">{current.address}</p>
                    {current.mixedFamilyNames && (
                        <p className="text-sm text-muted-foreground">
                            {t('guests.suggest.mixed')}
                        </p>
                    )}
                    <ul className="mt-2 grid gap-2 md:grid-cols-2">
                        {current.households.map((household) => (
                            <li key={household.id} className="text-sm">
                                <span className="font-medium">
                                    {household.name}
                                </span>
                                <ul className="mt-1 grid gap-1">
                                    {household.members.map((person) => (
                                        <li
                                            key={person.id}
                                            className="flex min-w-0 items-center justify-between gap-2"
                                        >
                                            <span className="truncate">
                                                {[
                                                    person.firstName,
                                                    person.lastName,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' ')}
                                            </span>
                                            <select
                                                aria-label={t(
                                                    'guests.suggest.moveLabel',
                                                    { name: person.firstName },
                                                )}
                                                className="h-9 max-w-[45%] rounded-md border bg-background px-2 text-xs"
                                                disabled={busy}
                                                value=""
                                                onChange={(event) =>
                                                    post(
                                                        move({
                                                            wedding: slug,
                                                            person: person.id,
                                                        }).url,
                                                        {
                                                            household_id:
                                                                event.target
                                                                    .value,
                                                        },
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    {t('guests.suggest.move')}
                                                </option>
                                                {current.households
                                                    .filter(
                                                        (other) =>
                                                            other.id !==
                                                            household.id,
                                                    )
                                                    .map((other) => (
                                                        <option
                                                            key={other.id}
                                                            value={other.id}
                                                        >
                                                            {other.name}
                                                        </option>
                                                    ))}
                                            </select>
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
                        {current.fits ? (
                            <Button
                                type="button"
                                disabled={busy}
                                onClick={() =>
                                    post(accept(slug).url, {
                                        household_ids: current.households.map(
                                            (household) => household.id,
                                        ),
                                    })
                                }
                            >
                                {t('guests.suggest.accept', {
                                    count: current.people,
                                })}
                            </Button>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {t('guests.suggest.tooBig', {
                                    count: current.people,
                                })}
                            </p>
                        )}
                        {suggestions.length > 1 && (
                            <nav
                                aria-label={t('guests.suggest.pagination')}
                                className="flex items-center gap-2"
                            >
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={t('guests.suggest.previous')}
                                    disabled={at === 0}
                                    onClick={() => setIndex(at - 1)}
                                >
                                    <ChevronLeft aria-hidden="true" />
                                </Button>
                                <p className="text-sm text-muted-foreground">
                                    {t('guests.suggest.page', {
                                        page: at + 1,
                                        count: suggestions.length,
                                    })}
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={t('guests.suggest.next')}
                                    disabled={at === suggestions.length - 1}
                                    onClick={() => setIndex(at + 1)}
                                >
                                    <ChevronRight aria-hidden="true" />
                                </Button>
                            </nav>
                        )}
                    </div>
                </div>
            </section>
        </>
    );
}
