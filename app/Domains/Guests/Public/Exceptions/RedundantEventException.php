<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * L'exception demandée pour une personne est celle que son groupe donne déjà : rien n'a été écrit. Le panneau d'un foyer
 * déduit l'état du groupe de l'exception ; une exception identique le fausserait (tâche 27c).
 */
final class RedundantEventException extends RuntimeException
{
    public static function sameAsGroups(): self
    {
        return new self('The exception is the same as what the groups of the person already give.');
    }
}
