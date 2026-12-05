<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Réponse résumée d'un invité. Tant que le RSVP n'existe pas (tâche 35), tout le monde est « en attente » : jamais un
 * faux « oui ». La réponse résumée « 2/3 » et le filtre par statut arrivent avec la tâche 35.
 */
#[TypeScript]
enum GuestResponseStatus: string
{
    case Pending = 'pending';
}
