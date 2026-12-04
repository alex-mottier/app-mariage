<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Un mariage auquel le compte appartient, tel que le sélecteur le montre (S8 : liste blanche, DTO, jamais un modèle).
 * Le slug est déjà public (sous-domaine du site) ; les prénoms des mariés arrivent avec la tâche 22.
 */
#[TypeScript]
final class UserWeddingData extends Data
{
    public function __construct(public string $slug) {}
}
