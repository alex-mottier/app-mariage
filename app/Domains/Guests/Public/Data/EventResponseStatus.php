<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Où en est une personne invitée pour un événement (tâche 35a) : elle vient, elle ne vient pas, ou n'a pas encore répondu
 * (aucune ligne de réponse).
 */
#[TypeScript]
enum EventResponseStatus: string
{
    case Yes = 'yes';
    case No = 'no';
    case Pending = 'pending';
}
