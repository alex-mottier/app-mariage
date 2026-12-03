<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use InvalidArgumentException;

/**
 * Chemin de fichier refusé : vide, absolu, ou qui pourrait sortir du dossier du mariage (`..`, `.`, segment vide,
 * antislash, octet nul).
 */
final class InvalidWeddingPath extends InvalidArgumentException
{
    public static function for(string $path): self
    {
        return new self(sprintf('Invalid wedding file path [%s]: expected a relative path without ".", ".." or empty segments.', addcslashes($path, "\0..\37")));
    }
}
