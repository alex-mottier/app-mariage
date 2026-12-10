<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Ce que le site du mariage dit au foyer de sa propre session (tâche 31c, S8) : les prénoms des siens, adultes d'abord,
 * rien d'autre (ni nom de famille, ni contact, ni régime, ni identifiant).
 */
#[TypeScript]
final class HouseholdGreetingData extends Data
{
    /**
     * @param  list<string>  $firstNames
     */
    public function __construct(public array $firstNames) {}
}
