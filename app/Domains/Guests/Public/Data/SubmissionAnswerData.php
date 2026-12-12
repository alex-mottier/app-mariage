<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une réponse d'un envoi (tâche 35a). `personName` vaut `null` si la personne a été retirée depuis (un +1 retiré), `eventName`
 * si l'événement a été supprimé.
 */
#[TypeScript]
final class SubmissionAnswerData extends Data
{
    public function __construct(public ?string $personName, public ?string $eventName, public AttendanceStatus $status) {}
}
