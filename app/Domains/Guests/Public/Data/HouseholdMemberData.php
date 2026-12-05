<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use App\Domains\Core\Public\PersonKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Un membre de la fiche d'un foyer (tâche 24b). */
#[TypeScript]
final class HouseholdMemberData extends Data
{
    public function __construct(
        public string $id,
        public string $firstName,
        public ?string $lastName,
        public PersonKind $kind,
        public ?string $email,
        public ?string $phone,
    ) {}
}
