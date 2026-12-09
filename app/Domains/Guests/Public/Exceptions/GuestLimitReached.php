<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * Le plafond de personnes du mariage est atteint (m58) : rien n'a été écrit. Le message ne donne que le plafond.
 */
final class GuestLimitReached extends RuntimeException
{
    public static function for(int $max): self
    {
        return new self("The wedding is limited to {$max} people.");
    }
}
