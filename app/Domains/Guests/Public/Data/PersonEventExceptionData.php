<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une exception posée sur une personne pour un événement (S8 : trois champs). `invited` vrai : invitée en plus de son
 * groupe ; faux : pas invitée malgré son groupe.
 */
#[TypeScript]
final class PersonEventExceptionData extends Data
{
    public function __construct(public string $personId, public string $eventId, public bool $invited) {}
}
