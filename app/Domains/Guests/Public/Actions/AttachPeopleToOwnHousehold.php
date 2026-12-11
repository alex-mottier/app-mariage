<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\HouseholdName;
use App\Support\Database\Atomically;

/**
 * Action : donne à chaque personne du mariage du contexte qui n'a pas de foyer un foyer d'une personne, à son nom (même
 * règle que `CreatePerson`). Rattrapage des données d'avant la règle « tout invité a un foyer » (24e1), lancé mariage par
 * mariage par la migration de rattachement, dans `WeddingContext::run` : aucune requête ne traverse les mariages.
 *
 * Les personnes supprimées en douceur sont rattachées aussi, et leur foyer porte la même date de suppression
 * (`deleted_at`) que la personne : aucun foyer vide n'apparaît dans la liste, et la copie du nom ne survit pas à la
 * personne. Attention : `$person->restore()` seul ne restaure PAS ce foyer, la personne restaurée reste alors rattachée à
 * un foyer supprimé ; la restauration (et la purge) de ces foyers avec la personne sera faite par la tâche 46c (m164).
 * Idempotent : une personne qui a déjà un
 * foyer n'est jamais touchée. Renvoie le nombre de personnes rattachées.
 *
 * @internal Réservée à la migration `2026_12_12_100000_attach_people_without_household` : inutile depuis la contrainte
 *           `people.household_id` non nul, et sans acteur ni audit. Aucun autre fichier ne doit la nommer (m165,
 *           `tests/Arch/AttachPeopleToOwnHouseholdTest.php`) ; à retirer avec la migration, une fois la prod migrée.
 */
final readonly class AttachPeopleToOwnHousehold
{
    public function __construct(private Atomically $atomically) {}

    public function __invoke(): int
    {
        return ($this->atomically)(function (): int {
            $attached = 0;

            foreach (Person::withTrashed()->whereNull('household_id')->orderBy('id')->cursor() as $person) {
                $household = new Household;
                $household->fill(['name' => HouseholdName::forPerson($person->first_name, $person->last_name)]);
                $household->deleted_at = $person->deleted_at;
                $household->save();

                $person->household_id = $household->id;
                $person->save();
                $attached++;
            }

            return $attached;
        });
    }
}
