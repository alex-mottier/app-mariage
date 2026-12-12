<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** L'historique des envois d'un foyer, du plus récent au plus ancien (tâche 35a, S8 : aucune santé, S12). */
#[TypeScript]
final class HouseholdResponseLogData extends Data
{
    /**
     * @param  list<HouseholdSubmissionData>  $submissions
     */
    public function __construct(public string $householdId, public string $householdName, public array $submissions) {}
}
