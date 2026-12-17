import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    ALL,
    fromSelectValue,
    hasFilter,
    type ResponseFilter,
    toSelectValue,
    withView,
    type GuestQuery,
} from '@/guests/filters';
import { t } from '@/guests/t';

type Option = App.Domains.Guests.Public.Data.GuestFilterOptionData;

type Props = {
    query: GuestQuery;
    households: readonly Option[];
    groups: readonly Option[];
    onChange: (query: GuestQuery) => void;
    /** Téléphone, vue Personnes avec `guests.edit` : bouton qui ouvre ou ferme le mode sélection (absent sinon). */
    selecting?: { active: boolean; onToggle: () => void };
};

/**
 * Barre d'outils de la liste : vue Personnes ou Foyers, filtre par foyer (vue Personnes), par groupe et par réponse (tâche 35b). Chaque changement
 * rejoue la requête (adresse partageable) ; le serveur ignore un identifiant qui n'est pas de ce mariage.
 */
export function GuestFilters({
    query,
    households,
    groups,
    onChange,
    selecting,
}: Props) {
    return (
        <div
            role="group"
            aria-label={t('guests.filter.label')}
            className="mb-4 flex flex-wrap items-center gap-2"
        >
            <ToggleGroup
                type="single"
                variant="outline"
                size="sm"
                value={query.view}
                aria-label={t('guests.view.label')}
                onValueChange={(view) => {
                    if (view === 'people' || view === 'households') {
                        onChange(withView(query, view));
                    }
                }}
            >
                <ToggleGroupItem value="people" className="px-3 max-md:h-9">
                    {t('guests.view.people')}
                </ToggleGroupItem>
                <ToggleGroupItem value="households" className="px-3 max-md:h-9">
                    {t('guests.view.households')}
                </ToggleGroupItem>
            </ToggleGroup>
            {query.view === 'people' && households.length > 0 && (
                <FilterSelect
                    label={t('guests.filter.household')}
                    allLabel={t('guests.filter.allHouseholds')}
                    value={query.household}
                    options={households}
                    onChange={(household) => onChange({ ...query, household })}
                />
            )}
            {groups.length > 0 && (
                <FilterSelect
                    label={t('guests.filter.group')}
                    allLabel={t('guests.filter.allGroups')}
                    value={query.group}
                    options={groups}
                    onChange={(group) => onChange({ ...query, group })}
                />
            )}
            <Select
                value={toSelectValue(query.response)}
                onValueChange={(next) =>
                    onChange({
                        ...query,
                        response: fromSelectValue(
                            next,
                        ) as ResponseFilter | null,
                    })
                }
            >
                <SelectTrigger
                    size="sm"
                    aria-label={t('guests.filter.response')}
                    className="min-w-40 max-md:data-[size=sm]:h-9"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>
                        {t('guests.filter.allResponses')}
                    </SelectItem>
                    <SelectItem value="answered">
                        {t('guests.response.answered')}
                    </SelectItem>
                    <SelectItem value="pending">
                        {t('guests.response.pending')}
                    </SelectItem>
                </SelectContent>
            </Select>
            {selecting && query.view === 'people' && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="max-md:h-9 md:hidden"
                    onClick={selecting.onToggle}
                >
                    {selecting.active
                        ? t('guests.selection.stop')
                        : t('guests.selection.start')}
                </Button>
            )}
            {hasFilter(query) && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="max-md:h-9"
                    onClick={() =>
                        onChange({
                            ...query,
                            household: null,
                            group: null,
                            response: null,
                        })
                    }
                >
                    {t('guests.filter.clear')}
                </Button>
            )}
        </div>
    );
}

function FilterSelect({
    label,
    allLabel,
    value,
    options,
    onChange,
}: {
    label: string;
    allLabel: string;
    value: string | null;
    options: readonly Option[];
    onChange: (value: string | null) => void;
}) {
    return (
        <Select
            value={toSelectValue(value)}
            onValueChange={(next) => onChange(fromSelectValue(next))}
        >
            <SelectTrigger
                size="sm"
                aria-label={label}
                className="min-w-40 max-md:data-[size=sm]:h-9"
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{allLabel}</SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.id} value={option.id}>
                        {option.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
