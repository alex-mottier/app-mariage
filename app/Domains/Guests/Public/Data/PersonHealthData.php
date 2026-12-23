<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Les allergies déclarées d'une personne, lues pour l'affichage du back-office (tâche 35c, S12). Seule la lecture de
 * `RevealPeopleHealth` en produit, pour un compte qui détient `guests.health.view`. `allergies` est `null` quand la valeur est
 * illisible (m119) : `readable` vaut alors `false`, la ligne s'affiche « illisible » et le reste de la liste n'est pas touché.
 */
#[TypeScript]
final class PersonHealthData extends Data
{
    public function __construct(
        public string $personId,
        public ?string $allergies,
        public bool $readable,
    ) {}
}
