<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une personne face à un événement auquel elle est invitée et ouvert aux réponses. `status` : sa réponse enregistrée, ou `null`
 * si elle n'a pas encore répondu (l'écran propose alors « oui »).
 */
#[TypeScript]
final class RsvpEventAnswerData extends Data
{
    public function __construct(public string $eventId, public ?AttendanceStatus $status) {}
}
