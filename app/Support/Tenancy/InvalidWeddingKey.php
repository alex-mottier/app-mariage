<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use InvalidArgumentException;

/**
 * Nom de clé de cache refusé : vide, ou avec des caractères qui ne restent pas une clé simple (espaces, `{}()/\@`).
 */
final class InvalidWeddingKey extends InvalidArgumentException
{
    public static function for(string $name): self
    {
        return new self(sprintf('Invalid wedding cache key name [%s]: use letters, digits and . _ : - only.', addcslashes($name, "\0..\37")));
    }
}
