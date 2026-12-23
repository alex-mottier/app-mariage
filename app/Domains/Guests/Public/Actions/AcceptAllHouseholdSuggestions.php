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
 * Action : accepte les propositions de foyers que les mariés ont vues (57b, A1). Le client envoie les groupes affichés (un
 * groupe = les identifiants des foyers d'une proposition) ; sous le verrou des invités, un groupe n'est fusionné que s'il est
 * encore exactement une proposition courante (mêmes foyers, ni plus ni moins) et qu'il tient dans un foyer. Tout autre groupe
 * (modifié depuis l'affichage, inconnu, d'un autre mariage, trop gros) est ignoré sans rien écrire. Un groupe aux noms de famille différents (`mixedFamilyNames`) n'est jamais fusionné ici : il ne s'accepte que seul (S1, 57b), et il est compté à part (`mixed`). `guests.edit` vérifié ici.
 * Renvoie le nombre de groupes fusionnés, ignorés et sautés car mixtes ; une seule transaction : tout ou rien.
 *
 * @throws GuestsEditRefused
 */
final readonly class AcceptAllHouseholdSuggestions
{
    public function __construct(private SerializedPerWedding $serialized, private ResolvePermissions $permissions, private SuggestHouseholds $suggest, private HouseholdMerger $merger) {}

    /**
     * @param  list<list<string>>  $groups
     * @return array{merged: int, ignored: int, mixed: int}
     */
    public function __invoke(User $actor, array $groups): array
    {
        if (! ($this->permissions)($actor)->has(Permission::GuestsEdit)) {
            throw GuestsEditRefused::notAllowed();
        }

        return ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($actor, $groups): array {
            $current = [];

            foreach (($this->suggest)() as $suggestion) {
                if ($suggestion->fits) {
                    $current[SuggestHouseholds::keyOf(array_map(fn ($household): string => $household->id, $suggestion->households))] = $suggestion->mixedFamilyNames;
                }
            }

            $merged = 0;
            $ignored = 0;
            $mixed = 0;

            foreach ($groups as $group) {
                $key = SuggestHouseholds::keyOf($group);

                if (! isset($current[$key])) {
                    $ignored++;

                    continue;
                }

                $isMixed = $current[$key];
                unset($current[$key]);

                if ($isMixed) {
                    $mixed++;

                    continue;
                }

                ($this->merger)($actor, explode(',', $key));
                $merged++;
            }

            return ['merged' => $merged, 'ignored' => $ignored, 'mixed' => $mixed];
        });
    }
}
