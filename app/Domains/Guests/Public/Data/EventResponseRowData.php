<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une personne invitée à un événement et sa réponse (tâche 35a, S8 : noms et identifiants, jamais de contact ni de santé).
 * `answeredAt` : date de sa dernière réponse (`c`), `null` sans réponse.
 */
#[TypeScript]
final class EventResponseRowData extends Data
{
    public function __construct(
        public string $personId,
        public string $name,
        public string $householdId,
        public string $householdName,
        public EventResponseStatus $status,
        public ?string $answeredAt,
    ) {}
}
