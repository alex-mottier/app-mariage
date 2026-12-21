<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Permission;
use App\Domains\Access\Public\Queries\ResolvePermissions;
use App\Domains\Guests\Internal\HouseholdMerger;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Domains\Guests\Public\Queries\SuggestHouseholds;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;

/**
 * Action : accepte d'un coup toutes les propositions de foyers du mariage du contexte (57b), calculées sous le verrou des
 * invités. Une proposition dont le total dépasse la taille maximale d'un foyer est laissée de côté (les mariés la règlent un
 * foyer à la fois). `guests.edit` vérifié ici. Renvoie le nombre de fusions faites ; une seule transaction : tout ou rien.
 *
 * @throws GuestsEditRefused
 */
final readonly class AcceptAllHouseholdSuggestions
{
    public function __construct(private SerializedPerWedding $serialized, private ResolvePermissions $permissions, private SuggestHouseholds $suggest, private HouseholdMerger $merger) {}

    public function __invoke(User $actor): int
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($actor): int {
            $merged = 0;

            foreach (($this->suggest)() as $suggestion) {
                if (! $suggestion->fits) {
                    continue;
                }

                ($this->merger)($actor, array_map(fn ($household): string => $household->id, $suggestion->households));
                $merged++;
            }

            return $merged;
        });
    }
}
