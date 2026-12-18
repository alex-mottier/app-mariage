<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un mariage vu de la console plateforme (S8, S11) : liste blanche, DTO, jamais un modèle. Slug (déjà public, sous-domaine du
 * site), prénoms et date `Y-m-d` ou null (« à définir »). Ni lieu, ni effectif, ni donnée de santé (S12).
 */
#[TypeScript]
final class PlatformWeddingData extends Data
{
    public function __construct(
        public string $slug,
        public ?string $partnerOne = null,
        public ?string $partnerTwo = null,
        public ?string $date = null,
    ) {}
}
