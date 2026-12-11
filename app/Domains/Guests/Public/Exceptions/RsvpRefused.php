<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use App\Domains\Guests\Public\Data\RsvpRefusal;
use RuntimeException;

/**
 * Réponse refusée par le serveur (tâche 32a) : rien n'a été écrit. `reason` ne distingue que deux cas, pour ne pas servir
 * d'oracle sur les événements des autres groupes. `personId` (32d) : la personne dont l'accompagnant est refusé, pour afficher le refus
 * sur son champ ; `null` pour un refus des réponses.
 */
final class RsvpRefused extends RuntimeException
{
    public function __construct(public readonly RsvpRefusal $reason, public readonly ?string $personId = null)
    {
        parent::__construct('RSVP refused: '.$reason->value);
    }
}
