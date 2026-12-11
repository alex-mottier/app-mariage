<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Réponse d'une personne à un événement (tâche 32a) : elle vient, ou non. Pas d'état « sans réponse » : l'absence de ligne
 * en est un.
 */
#[TypeScript]
enum AttendanceStatus: string
{
    case Yes = 'yes';
    case No = 'no';
}
