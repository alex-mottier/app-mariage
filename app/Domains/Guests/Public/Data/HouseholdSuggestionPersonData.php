<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Une personne d'un foyer proposé (57c) : de quoi la choisir et la déplacer vers un autre foyer de la proposition. */
#[TypeScript]
final class HouseholdSuggestionPersonData extends Data
{
    public function __construct(public string $id, public string $firstName, public ?string $lastName) {}
}
