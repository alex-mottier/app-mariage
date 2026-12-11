<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Motif d'un refus de réponse (tâche 32a). `Closed` : la date limite est passée (l'écran affiche les réponses figées).
 * `Refused` : tout le reste (personne ou événement hors du foyer, événement non invité, supprimé ou fermé aux réponses, envoi
 * vide ou en double), sans détail.
 */
#[TypeScript]
enum RsvpRefusal: string
{
    case Closed = 'closed';
    case Refused = 'refused';
}
