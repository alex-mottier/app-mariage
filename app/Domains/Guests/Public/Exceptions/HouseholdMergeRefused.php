<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Exceptions;

use RuntimeException;

/** Une fusion de foyers refusée : la proposition ne tient plus (adresses différentes ou foyers en moins de deux). */
final class HouseholdMergeRefused extends RuntimeException
{
    public static function stale(): self
    {
        return new self('The suggested households no longer share the same address.');
    }
}
