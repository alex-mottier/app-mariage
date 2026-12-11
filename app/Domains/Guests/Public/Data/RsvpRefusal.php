<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Motif d'un refus de réponse (tâche 32a). `Closed` : la date limite est passée (l'écran affiche les réponses figées).
 * `Refused` : tout le reste (personne ou événement hors du foyer, événement non invité, supprimé ou fermé aux réponses, envoi
 * vide ou en double), sans détail. Accompagnant (32d) : `Full` (plafond de personnes du foyer ou du mariage atteint), `InvalidName` (prénom vide, trop long, ou texte qui n'est pas un nom).
 */
#[TypeScript]
enum RsvpRefusal: string
{
    case Closed = 'closed';
    case Refused = 'refused';
    case Full = 'full';
    case InvalidName = 'invalid_name';
}
