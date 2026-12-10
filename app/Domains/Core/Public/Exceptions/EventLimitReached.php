<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Exceptions;

use RuntimeException;

/**
 * Le plafond d'événements du mariage est atteint (m87) : rien n'a été écrit. Le message ne donne que le plafond.
 */
final class EventLimitReached extends RuntimeException
{
    public static function for(int $max): self
    {
        return new self("The wedding is limited to {$max} events.");
    }
}
