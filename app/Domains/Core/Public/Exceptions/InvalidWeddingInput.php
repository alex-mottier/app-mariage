<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Exceptions;

use InvalidArgumentException;

/**
 * Saisie de création d'un mariage refusée (prénom vide, trop long ou sur plusieurs lignes, date illisible). Rien n'est écrit.
 */
final class InvalidWeddingInput extends InvalidArgumentException
{
    public static function for(string $field): self
    {
        return new self("The {$field} of the wedding is not valid.");
    }
}
