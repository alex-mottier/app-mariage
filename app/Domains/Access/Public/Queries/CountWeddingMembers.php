<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Queries;

use App\Domains\Access\Internal\Membership;

/**
 * Query : nombre d'appartenances du mariage du contexte (S5 : borné par le scope de `Membership`, fail-closed sans
 * contexte). Un nombre seulement, jamais un compte ni une adresse : l'Accueil s'en sert pour savoir si le mariage
 * est porté par un seul compte.
 */
final readonly class CountWeddingMembers
{
    public function __invoke(): int
    {
        return Membership::query()->count();
    }
}
