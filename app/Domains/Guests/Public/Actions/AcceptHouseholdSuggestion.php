<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Core\Internal\Household;
use App\Domains\Guests\Internal\HouseholdMerger;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Exceptions\HouseholdFull;
use App\Domains\Guests\Public\Exceptions\HouseholdMergeRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Domains\Guests\Public\Queries\SuggestHouseholds;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : fusionne les foyers d'une proposition (`SuggestHouseholds`, 57b) dans le plus ancien. `guests.edit` vérifié ici
 * (défense en profondeur). Un foyer inconnu ou d'un autre mariage lève `ModelNotFoundException` (404, S5) ; des adresses qui ne
 * concordent plus, `HouseholdMergeRefused` ; un total au-delà de la taille maximale d'un foyer, `HouseholdFull`. Rien n'est
 * écrit en cas de refus. Renvoie l'identifiant du foyer gardé.
 *
 * @throws GuestsEditRefused
 * @throws ModelNotFoundException
 * @throws HouseholdMergeRefused
 * @throws HouseholdFull
 */
final readonly class AcceptHouseholdSuggestion
{
    public function __construct(private SerializedPerWedding $serialized, private ResolvePermissions $permissions, private SuggestHouseholds $suggest, private HouseholdMerger $merger) {}

    /**
     * @param  list<string>  $householdIds
     */
    public function __invoke(User $actor, array $householdIds): string
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($actor, $householdIds): string {
            $ids = array_values(array_unique(array_map(strtolower(...), $householdIds)));

            if (Household::query()->whereIn('id', $ids)->count() !== count($ids)) {
                throw (new ModelNotFoundException)->setModel(Household::class, $ids);
            }

            $key = SuggestHouseholds::keyOf($ids);

            foreach (($this->suggest)() as $suggestion) {
                if (SuggestHouseholds::keyOf(array_map(fn ($household): string => $household->id, $suggestion->households)) === $key) {
                    return ($this->merger)($actor, $ids);
                }
            }

            throw HouseholdMergeRefused::stale();
        });
    }
}
