<?php

declare(strict_types=1);

namespace App\Domains\Home\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que l'Accueil d'un mariage affiche (S8 : liste blanche, DTO, jamais un modèle) : prénoms, date `Y-m-d` (ou null,
 * « à définir »), lieu facultatif, jour de création du mariage `Y-m-d` (début de la frise ; null si inconnu, la frise est alors omise) et les prochaines actions déduites, dans
 * l'ordre. Rien d'autre : pas de compteur ni de montant tant que leur module n'existe pas.
 */
#[TypeScript]
final class WeddingHomeData extends Data
{
    /**
     * @param  list<NextActionKey>  $nextActions
     */
    public function __construct(
        public ?string $partnerOne,
        public ?string $partnerTwo,
        public ?string $date,
        public ?string $createdOn,
        public ?string $venue,
        public array $nextActions,
    ) {}
}
