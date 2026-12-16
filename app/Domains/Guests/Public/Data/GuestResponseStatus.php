<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Réponse résumée d'une personne ou d'un foyer (tâche 35b). Seuls les événements ouverts aux réponses comptent. `Answered` :
 * tout ce à quoi la personne est invitée a une réponse (oui ou non) ; un foyer est `Answered` quand toutes ses personnes
 * invitées le sont. `Pending` : il reste au moins une réponse à recevoir. `None` : rien à répondre (aucune invitation à un
 * événement ouvert) ; ni « répondu » ni « en attente », donc absent des deux filtres.
 */
#[TypeScript]
enum GuestResponseStatus: string
{
    case Pending = 'pending';
    case Answered = 'answered';
    case None = 'none';
}
