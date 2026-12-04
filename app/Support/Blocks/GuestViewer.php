<?php

declare(strict_types=1);

namespace App\Support\Blocks;

/**
 * Le foyer qui regarde le site (jamais un invité isolé : l'unité d'accès est le foyer). Porte l'identifiant du mariage
 * auquel il appartient : tout code qui s'en sert le compare au contexte courant (fail-closed, S5, S8).
 * Absent (`null` partout ailleurs) = visiteur anonyme.
 */
final readonly class GuestViewer
{
    /** @param  list<string>  $groupIds */
    public function __construct(
        public string $weddingId,
        public string $householdId,
        public array $groupIds,
    ) {}
}
