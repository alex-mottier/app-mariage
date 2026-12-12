<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Un changement d'accompagnant d'un envoi (m174) ; `personName` vaut `null` si le +1 a été retiré depuis. */
#[TypeScript]
final class SubmissionCompanionData extends Data
{
    public function __construct(public CompanionChangeKind $kind, public ?string $personName) {}
}
