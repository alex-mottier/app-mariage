<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Core\Internal\Person;

/**
 * Les liens +1 du mariage du contexte, pour l'affichage du back-office (32c2) : pour chaque personne qui amène un +1, le nom
 * de ce +1 ; pour chaque +1, le prénom de celle qui l'amène. Deux requêtes, quel que soit le nombre de personnes ; les
 * personnes supprimées en douceur n'y figurent pas (scope du modèle). Aucun autre champ n'est lu (S8, S12).
 */
final readonly class PlusOneLinks
{
    /**
     * @return array{plusOneNameOf: array<string, string>, bringerFirstNameOf: array<string, string>}
     */
    public function __invoke(): array
    {
        $plusOnes = Person::query()->whereNotNull('plus_one_of')->get(['id', 'first_name', 'last_name', 'plus_one_of']);

        if ($plusOnes->isEmpty()) {
            return ['plusOneNameOf' => [], 'bringerFirstNameOf' => []];
        }

        $bringers = Person::query()->whereIn('id', $plusOnes->pluck('plus_one_of')->all())->get(['id', 'first_name'])->keyBy('id');
        $plusOneNameOf = [];
        $bringerFirstNameOf = [];

        foreach ($plusOnes as $plusOne) {
            $bringerId = (string) $plusOne->plus_one_of;
            $bringer = $bringers->get($bringerId);

            if (! $bringer instanceof Person) {
                continue;
            }

            $plusOneNameOf[$bringerId] = trim($plusOne->first_name.' '.$plusOne->last_name);
            $bringerFirstNameOf[$plusOne->id] = $bringer->first_name;
        }

        return ['plusOneNameOf' => $plusOneNameOf, 'bringerFirstNameOf' => $bringerFirstNameOf];
    }
}
