<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * La modification d'un foyer est refusée parce qu'elle retirerait une personne liée à un compte du mariage (m72) : rien
 * n'a été écrit. Le message ne dit pas quelle personne.
 */
final class HouseholdUpdateRefused extends RuntimeException
{
    public static function linkedAccount(): self
    {
        return new self('A person linked to an account cannot be removed from a household.');
    }
}
