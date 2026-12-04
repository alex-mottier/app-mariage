<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un mariage auquel le compte appartient, tel que le shell le montre (S8 : liste blanche, DTO, jamais un modèle) :
 * identité (slug, prénoms, date `Y-m-d` ou null si « à définir », lieu facultatif) et les préférences **du compte** pour ce mariage :
 * `pinRank` (1 = premier épinglé, null = non épinglé) et `recentRank` (1 = ouvert le plus récemment, null = jamais
 * ouvert). Des rangs, jamais les dates d'ouverture. Le slug est déjà public (sous-domaine du site) ; les prénoms et la
 * date ne sortent que pour un mariage du compte (`ListUserWeddings`). Pas de lieu, d'effectif ni de compteur : ils
 * arrivent avec leurs modules, jamais en faux chiffre.
 */
#[TypeScript]
final class UserWeddingData extends Data
{
    public function __construct(
        public string $slug,
        public ?string $partnerOne = null,
        public ?string $partnerTwo = null,
        public ?string $date = null,
        public ?int $pinRank = null,
        public ?int $recentRank = null,
        public ?string $venue = null,
    ) {}
}
