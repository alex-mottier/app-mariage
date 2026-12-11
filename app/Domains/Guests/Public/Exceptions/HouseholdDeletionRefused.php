<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/**
 * La suppression d'un foyer est refusée parce qu'une de ses personnes est liée à un compte du mariage (m72) : rien n'a été
 * supprimé. Le message ne dit pas quelle personne.
 */
final class HouseholdDeletionRefused extends RuntimeException
{
    public static function linkedAccount(): self
    {
        return new self('A household with a person linked to an account cannot be deleted.');
    }
}
