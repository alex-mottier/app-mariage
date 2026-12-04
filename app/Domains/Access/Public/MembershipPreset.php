<?php

declare(strict_types=1);

namespace App\Domains\Access\Public;

/**
 * Préréglage de départ d'une appartenance. Les permissions fines (grants) et le contenu des préréglages arrivent avec
 * la tâche 19 ; ici il ne sert qu'à nommer le rôle.
 */
enum MembershipPreset: string
{
    case Couple = 'couple';
    case CoOrganizer = 'co_organizer';
}
