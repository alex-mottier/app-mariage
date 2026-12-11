<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * Le foyer a déjà le nombre maximal de personnes : rien n'a été écrit. Le message ne donne que le plafond.
 */
final class HouseholdFull extends RuntimeException
{
    public static function for(int $max): self
    {
        return new self("A household is limited to {$max} people.");
    }
}
