<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Data\HouseholdInput;

/**
 * Résultat de l'analyse d'un tableur : les foyers à créer et les lignes écartées (numéro du tableur et code de raison).
 */
final readonly class ParsedImport
{
    /**
     * @param  list<HouseholdInput>  $households
     * @param  list<array{row: int, reason: string}>  $problems
     */
    public function __construct(public array $households, public array $problems) {}

    public function peopleCount(): int
    {
        return array_sum(array_map(fn (HouseholdInput $household): int => count($household->members), $this->households));
    }
}
