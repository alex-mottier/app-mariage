<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Core\Internal\Household;
use App\Domains\Guests\Internal\AddressKey;
use App\Domains\Guests\Public\Data\HouseholdSuggestionData;
use App\Domains\Guests\Public\Data\HouseholdSuggestionMemberData;
use App\Domains\Guests\Public\Data\HouseholdSuggestionPersonData;
use Illuminate\Support\Str;

/**
 * Query : propose de fusionner les foyers du mariage du contexte (importés ou saisis à la main) dont l'adresse normalisée
 * (casse, accents, ponctuation, espaces : `AddressKey`) est identique et non vide (57b, S5). Jamais de regroupement sans
 * adresse commune : le nom seul ne suffit pas, et deux foyers sans adresse ne se regroupent pas. Le foyer gardé est le plus
 * ancien (identifiant UUIDv7 croissant). Les foyers supprimés n'y figurent pas.
 */
final readonly class SuggestHouseholds
{
    /** @return list<HouseholdSuggestionData> */
    public function __invoke(): array
    {
        $groups = [];

        foreach (Household::query()->whereNotNull('address')->withCount('people')->with(['people' => fn ($people) => $people->orderBy('last_name')->orderBy('first_name')])->orderBy('id')->get() as $household) {
            $key = AddressKey::of($household->address);

            if ($key !== null) {
                $groups[$key][] = $household;
            }
        }

        $max = config()->integer('guests.max_household_members', 20);
        $suggestions = [];

        foreach ($groups as $households) {
            if (count($households) < 2) {
                continue;
            }

            $people = array_sum(array_map(self::peopleOf(...), $households));

            $suggestions[] = new HouseholdSuggestionData(
                $households[0]->id,
                (string) $households[0]->address,
                array_map(fn (Household $household): HouseholdSuggestionMemberData => new HouseholdSuggestionMemberData($household->id, $household->name, self::peopleOf($household), self::membersOf($household)), $households),
                $people,
                $people <= $max,
                count(array_unique(array_map(fn (Household $household): string => self::nameKey($household->name), $households))) > 1,
            );
        }

        return $suggestions;
    }

    /** @return list<HouseholdSuggestionPersonData> */
    private static function membersOf(Household $household): array
    {
        return array_values($household->people->map(fn ($person): HouseholdSuggestionPersonData => new HouseholdSuggestionPersonData($person->id, $person->first_name, $person->last_name))->all());
    }

    /**
     * Clé d'un groupe d'identifiants : l'ensemble de foyers, sans ordre ni doublon de casse. Deux groupes ont la même clé
     * s'ils désignent exactement les mêmes foyers (A1 : on ne fusionne que ce que les mariés ont vu).
     *
     * @param  list<string>  $householdIds
     */
    public static function keyOf(array $householdIds): string
    {
        $ids = array_values(array_unique(array_map(strtolower(...), $householdIds)));
        sort($ids);

        return implode(',', $ids);
    }

    /** Nom de famille comparable : sans casse, accents ni espaces superflus (S1). */
    private static function nameKey(string $name): string
    {
        return (string) preg_replace('/\s+/u', ' ', mb_strtolower(trim(Str::ascii($name))));
    }

    private static function peopleOf(Household $household): int
    {
        $count = $household->getAttribute('people_count');

        return is_numeric($count) ? (int) $count : 0;
    }
}
