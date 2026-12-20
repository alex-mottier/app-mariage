<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * La fiche d'un mariage vue de la console plateforme (S8, S11) : liste blanche, DTO, jamais un modèle. Slug, prénoms, date
 * `Y-m-d` ou null, adresse du site. Ni lieu, ni effectif, ni donnée de santé (S12), ni identifiant interne.
 */
#[TypeScript]
final class PlatformWeddingDetailData extends Data
{
    public function __construct(
        public string $slug,
        public ?string $partnerOne,
        public ?string $partnerTwo,
        public ?string $date,
        public string $siteUrl,
    ) {}
}
